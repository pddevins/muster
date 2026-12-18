<?php

namespace App\Console\Commands;

use App\Muster\Alerts\Ntfy;
use App\Plugins\Google\GmailShipments;
use App\Plugins\Google\GoogleCalendar;
use App\Muster\SourceFactory;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

#[Signature('muster:digest {--dry-run : Print the digest instead of sending it}')]
#[Description('Send the morning digest to ntfy: calendar, packages, job search, mail, overdue items, services')]
class MusterDigest extends Command
{
    public function handle(SourceFactory $sources, GoogleCalendar $calendar, Ntfy $ntfy): int
    {
        $text = $this->build($sources, $calendar);
        $title = 'Today: '.CarbonImmutable::now(config('muster.timezone'))->format('l, M j');

        if ($this->option('dry-run')) {
            $this->line("<options=bold>{$title}</>\n{$text}");

            return self::SUCCESS;
        }
        $ntfy->send($title, $text, 3, ['sunrise']);
        $this->info('Digest sent.');

        return self::SUCCESS;
    }

    public function build(SourceFactory $sources, GoogleCalendar $calendar): string
    {
        $tz = config('muster.timezone');
        $now = CarbonImmutable::now($tz);
        $sections = [];

        // Calendar
        if ($calendar->available()) {
            try {
                $events = collect($calendar->events(1));
                $today = $events->filter(fn ($e) => substr($e['start'], 0, 10) === $now->toDateString());
                $lines = $today->map(fn ($e) => ($e['all_day'] ? 'All day' : CarbonImmutable::parse($e['start'])->setTimezone($tz)->format('g:i a')).'  '.$e['title'])->all();
                $tomorrow = $events->count() - $today->count();
                $sections[] = "📅 CALENDAR\n".($lines ? implode("\n", $lines) : 'Nothing today.').($tomorrow ? "\n({$tomorrow} tomorrow)" : '');
            } catch (Throwable $e) {
                $sections[] = "📅 CALENDAR\nCouldn't load: {$e->getMessage()}";
            }
        }

        // Packages arriving today or tomorrow, out for delivery, late or in trouble
        $shipments = app(GmailShipments::class);
        if ($shipments->available()) {
            try {
                $soon = [$now->toDateString(), $now->addDay()->toDateString()];
                $lines = collect($shipments->current())
                    ->filter(fn ($s) => $s['status'] !== 'delivered' && ($s['late'] || $s['status'] !== 'on_the_way' || in_array($s['eta'], $soon, true)))
                    ->map(fn ($s) => '• '.$s['label'].': '.match (true) {
                        $s['status'] === 'problem' => '⚠ delivery problem',
                        $s['late'] => '⚠ late, was due '.CarbonImmutable::parse($s['eta'])->format('M j'),
                        $s['status'] === 'out_for_delivery' => 'out for delivery',
                        default => $s['eta'] === $soon[0] ? 'arriving today' : 'arriving tomorrow',
                    })->values()->all();
                if ($lines) {
                    $sections[] = "📦 PACKAGES\n".implode("\n", $lines);
                }
            } catch (Throwable $e) {
                $sections[] = "📦 PACKAGES\nCouldn't load: {$e->getMessage()}";
            }
        }

        // Job search
        foreach ($sources->widgetsOfType('career-ops') as [$project, $widget]) {
            $d = $sources->run($project, $widget)['data'];
            if (! $d) {
                continue;
            }
            $lines = [];
            foreach ($d['interviews'] as $iv) {
                $flag = ($iv['on_calendar'] ?? null) === false ? ' ⚠ not on calendar' : '';
                $lines[] = "• {$iv['company']}: {$iv['round']}, {$iv['status']}{$flag}";
            }
            $lines[] = "{$d['applied_7d']} applied in 7 days, {$d['applied_30d']} in 30. Shortlist: {$d['shortlist']['open']} open.";
            foreach (array_slice($d['shortlist']['rows'], 0, 3) as $row) {
                $lines[] = "  {$row['rank']}. {$row['company']}, {$row['role']} ({$row['score']})";
            }
            foreach ($d['calendar']['unlogged'] ?? [] as $u) {
                $lines[] = "⚠ {$u['title']} is on the calendar but not in active-interviews.md";
            }
            $sections[] = "💼 JOB SEARCH\n".implode("\n", $lines);
        }

        // Mail from the last day
        foreach ($sources->widgetsOfType('gmail') as [$project, $widget]) {
            $d = $sources->run($project, $widget)['data'];
            if (! ($d['connected'] ?? false) || ! isset($d['messages'])) {
                continue;
            }
            $recent = collect($d['messages'])->filter(fn ($m) => $m['date'] && CarbonImmutable::parse($m['date'])->gt($now->subDay()));
            $lines = $recent->map(fn ($m) => '• '.ucfirst($m['signal']).': '.($m['app']['company'] ?? $m['sender']))->values()->all();
            if ($d['mismatches']) {
                $lines[] = "⚠ {$d['mismatches']} email(s) disagree with the tracker. Fix it in Muster.";
            }
            if ($lines) {
                $sections[] = "✉️ MAIL, LAST 24 HOURS\n".implode("\n", $lines);
            }
        }

        // Overdue checklist items and decisions waiting
        $todo = [];
        foreach ($sources->widgetsOfType('checklist') as [$project, $widget]) {
            $d = $sources->run($project, $widget)['data'];
            foreach ($d['sections'] ?? [] as $s) {
                foreach ($s['items'] as $item) {
                    if ($item['overdue']) {
                        $todo[] = "• {$project->name}: {$item['title']} (target ".CarbonImmutable::parse($item['due'])->format('M j').')';
                    }
                }
            }
        }
        foreach ($sources->widgetsOfType('phases') as [$project, $widget]) {
            foreach ($sources->run($project, $widget)['data']['lists'] ?? [] as $list) {
                foreach ($list['rows'] as $row) {
                    $todo[] = "• {$project->name}: decide {$row[0]} ".Str::limit($row[1] ?? '', 60);
                }
            }
        }
        if ($todo) {
            $sections[] = "🗂 OVERDUE AND WAITING ON YOU\n".implode("\n", array_slice($todo, 0, 8)).(count($todo) > 8 ? "\n…and ".(count($todo) - 8).' more' : '');
        }

        // Homelab
        $lab = [];
        foreach ($sources->widgetsOfType('endpoints') as [$project, $widget]) {
            $d = $sources->run($project, $widget)['data'];
            if ($d) {
                $down = collect($d['endpoints'])->where('up', false)->pluck('name')->all();
                $lab[] = "{$d['up']} of {$d['total']} services answering".($down ? ' (down: '.implode(', ', $down).')' : '');
            }
        }
        foreach ($sources->widgetsOfType('proxmox') as [$project, $widget]) {
            $r = $sources->run($project, $widget);
            if ($r['error']) {
                $lab[] = "Proxmox: couldn't read status ({$r['error']})";
            } elseif ($r['data']['configured'] ?? false) {
                $p = $r['data']['problems'];
                $lab[] = $p ? 'Proxmox: '.implode('; ', array_column($p, 'text')) : 'Proxmox: healthy';
            }
        }
        if ($lab) {
            $sections[] = "🖥 SERVICES\n".implode("\n", $lab);
        }

        // ntfy turns messages over 4096 bytes into attachments.
        return Str::limit(implode("\n\n", $sections), 3900);
    }
}
