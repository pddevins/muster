<?php

namespace App\Console\Commands;

use App\Muster\Alerts\AlertState;
use App\Muster\Alerts\Ntfy;
use App\Muster\SourceFactory;
use App\Plugins\Google\GmailShipments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('muster:alerts {--dry-run : Print what would be sent, send nothing, keep the saved state}')]
#[Description('Push ntfy alerts for services that went down, Proxmox problems, and new interview or rejection mail, and package delivery problems')]
class MusterAlerts extends Command
{
    /** Proxmox problems a host with `host_alerts: true` already reports itself. */
    private const HOST_REPORTS = ['timer:', 'unit:'];

    private array $outbox = [];

    public function handle(SourceFactory $sources, Ntfy $ntfy): int
    {
        $this->outbox = [];
        if (! config('muster.ntfy.alerts') && ! $this->option('dry-run')) {
            return self::SUCCESS;
        }
        $state = new AlertState;
        $threshold = max(1, (int) config('muster.ntfy.down_after'));

        // Services that stop answering.
        $down = [];
        foreach ($sources->widgetsOfType('endpoints') as [$project, $widget]) {
            $r = $sources->run($project, $widget + ['cache_seconds' => 0]);
            foreach ($r['data']['endpoints'] ?? [] as $e) {
                if (! $e['up']) {
                    $down['ep:'.$e['url']] = "{$e['name']} isn't answering ({$project->name})";
                }
            }
        }
        $this->track($state, 'endpoints', $down, $threshold, 'Service down', 'Service back');

        // Proxmox: guests down, old backups, ZFS, storage, or the host unreachable.
        foreach ($sources->widgetsOfType('proxmox') as [$project, $widget]) {
            $r = $sources->run($project, $widget + ['cache_seconds' => 0]);
            $host = $widget['host'] ?? '?';
            $problems = [];
            if ($r['error']) {
                $problems["unreachable:{$host}"] = "Can't read Proxmox status from {$host}: {$r['error']}";
            } elseif ($r['data']['configured'] ?? false) {
                foreach ($r['data']['problems'] as $p) {
                    if (empty($widget['host_alerts']) || ! \Illuminate\Support\Str::startsWith($p['key'], self::HOST_REPORTS)) {
                        $problems[$p['key']] = $p['text'];
                    }
                }
            }
            $this->track($state, "proxmox:{$host}", $problems, $threshold, 'Proxmox problem', 'Proxmox resolved');
        }

        // New interview or rejection mail. The first run only records what's there.
        foreach ($sources->widgetsOfType('gmail') as [$project, $widget]) {
            $r = $sources->run($project, $widget);
            if (! ($r['data']['connected'] ?? false) || empty($r['data']['messages'])) {
                continue;
            }
            $seen = $state->get('gmail:seen', []);
            $seeded = $state->get('gmail:seeded', false);
            foreach ($r['data']['messages'] as $m) {
                if (in_array($m['id'], $seen, true)) {
                    continue;
                }
                $seen[] = $m['id'];
                if (! $seeded || ! in_array($m['signal'], ['interview', 'rejection'], true)) {
                    continue;
                }
                $who = $m['app'] ? "{$m['app']['company']} (#{$m['app']['id']})" : $m['sender'];
                $tracker = $m['app'] ? "\nTracker says {$m['app']['status']}".($m['mismatch'] ? ", {$m['suggest']} is one click away in Muster." : '.') : '';
                $this->queue(
                    $m['signal'] === 'interview' ? "Interview mail: {$who}" : "Rejection: {$who}",
                    "{$m['subject']}{$tracker}",
                    $m['signal'] === 'interview' ? 4 : 3,
                    [$m['signal'] === 'interview' ? 'calendar' : 'envelope'],
                    $m['gmail_url'],
                );
            }
            $state->put('gmail:seen', array_slice($seen, -1000));
            $state->put('gmail:seeded', true);
        }

        // Packages with a delivery problem (exception, failed attempt, delay), once per email.
        $shipments = app(GmailShipments::class);
        if ($shipments->available()) {
            try {
                $packages = $shipments->current();
            } catch (\Throwable $e) {
                $packages = [];
                $this->warn("Shipments: {$e->getMessage()}");
            }
            $seen = $state->get('shipments:seen', []);
            $seeded = $state->get('shipments:seeded', false);
            foreach ($packages as $s) {
                if ($s['status'] !== 'problem' || in_array($s['message'], $seen, true)) {
                    continue;
                }
                $seen[] = $s['message'];
                if ($seeded) {
                    $number = $s['tracking'] ? "\n".trim(($s['carrier'] ?? '')." {$s['tracking']}") : '';
                    $this->queue("Package problem: {$s['label']}", "{$s['subject']}{$number}", 4, ['package'], $s['track_url'] ?? $s['gmail_url']);
                }
            }
            $state->put('shipments:seen', array_slice($seen, -500));
            $state->put('shipments:seeded', true);
        }

        foreach ($this->outbox as $n) {
            if ($this->option('dry-run')) {
                $this->line("<options=bold>[p{$n['priority']}] {$n['title']}</>\n{$n['message']}\n");

                continue;
            }
            $ntfy->send($n['title'], $n['message'], $n['priority'], $n['tags'], $n['click']);
        }

        if (! $this->option('dry-run')) {
            $state->save();
        }
        $this->info(count($this->outbox).' notification(s)'.($this->option('dry-run') ? ' (dry run)' : '').'.');

        return self::SUCCESS;
    }

    /**
     * Count consecutive sightings of each problem. Alert when one reaches the
     * threshold; say so when an alerted problem clears. One message per group.
     *
     * @param  array<string, string>  $current  problem key => text
     */
    private function track(AlertState $state, string $group, array $current, int $threshold, string $titleNew, string $titleResolved): void
    {
        $prev = $state->get("problems:{$group}", []);
        $next = [];
        $new = [];
        $resolved = [];

        foreach ($current as $key => $text) {
            $count = ($prev[$key]['count'] ?? 0) + 1;
            $alerted = $prev[$key]['alerted'] ?? false;
            if (! $alerted && $count >= $threshold) {
                $new[] = $text;
                $alerted = true;
            }
            $next[$key] = ['count' => $count, 'alerted' => $alerted, 'text' => $text];
        }
        foreach ($prev as $key => $p) {
            if (! isset($current[$key]) && ($p['alerted'] ?? false)) {
                $resolved[] = $p['text'];
            }
        }
        $state->put("problems:{$group}", $next);

        if ($new) {
            $this->queue(count($new) === 1 ? "{$titleNew}: ".trim(strtok($new[0], '(')) : "{$titleNew}s: ".count($new), '⚠ '.implode("\n⚠ ", $new), 4, ['warning']);
        }
        if ($resolved) {
            $this->queue($titleResolved, '✓ Cleared: '.implode("\n✓ Cleared: ", $resolved), 2, ['white_check_mark']);
        }
    }

    private function queue(string $title, string $message, int $priority, array $tags, ?string $click = null): void
    {
        $this->outbox[] = compact('title', 'message', 'priority', 'tags', 'click');
    }
}
