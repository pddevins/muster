<?php

namespace App\Plugins\Proxmox;

use App\Muster\Sources\Source;
use App\Muster\Project;
use App\Muster\ProjectRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Proxmox host status: node load, guests, storage, ZFS health, backup age and
 * host timers. Reads the JSON printed by /usr/local/sbin/muster-status on the
 * host (source in extras/proxmox/), reached over SSH with a key whose
 * authorized_keys entry forces that one command, so the key can do nothing else.
 *
 *   type: proxmox
 *   host: pve.home.arpa
 *   key: ~/.ssh/muster_ed25519
 *   backup_max_days: 8
 *   host_alerts: false     # true if the host already pushes its own alert when a timer or unit fails
 */
class ProxmoxSource implements Source
{
    public static function type(): string
    {
        return 'proxmox';
    }

    public function title(array $options): string
    {
        return 'Proxmox';
    }

    public function snapshot(Project $project, array $options): array
    {
        $host = (string) ($options['host'] ?? throw new RuntimeException('proxmox widget needs `host:`'));
        $key = ProjectRegistry::expandPath((string) ($options['key'] ?? '~/.ssh/muster_ed25519'));
        if (! is_file($key)) {
            return ['configured' => false, 'key' => $key, 'host' => $host];
        }

        $json = Cache::remember('proxmox:'.md5($host.$key), (int) ($options['cache_seconds'] ?? 60), function () use ($host, $key, $options) {
            $r = Process::timeout(30)->run([
                'ssh', '-i', $key, '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=5',
                '-o', 'StrictHostKeyChecking=yes', ($options['user'] ?? 'root').'@'.$host,
            ]);
            if (! $r->successful()) {
                throw new RuntimeException('SSH to '.$host.' failed: '.trim($r->errorOutput() ?: 'exit '.$r->exitCode()));
            }

            return $r->output();
        });

        return self::parse($json, (int) ($options['backup_max_days'] ?? 8));
    }

    /** Turn the host's JSON into widget data, with problems worked out. */
    public static function parse(string $json, int $backupMaxDays = 8): array
    {
        $s = json_decode($json, true);
        if (! is_array($s) || ! isset($s['guests'])) {
            throw new RuntimeException('muster-status returned something that is not its JSON.');
        }
        $now = $s['time'] ?? time();
        $problems = [];

        foreach ($s['guests'] as &$g) {
            $g['backup'] = $s['backups'][(string) $g['vmid']]['time'] ?? null;
            $g['backup_days'] = $g['backup'] ? intdiv($now - $g['backup'], 86400) : null;
            if ($g['onboot'] && $g['status'] !== 'running') {
                $problems[] = ['key' => "guest-down:{$g['vmid']}", 'text' => "{$g['vmid']} {$g['name']} is {$g['status']}"];
            }
            if ($g['backup'] === null) {
                $problems[] = ['key' => "no-backup:{$g['vmid']}", 'text' => "{$g['vmid']} {$g['name']} has no backup"];
            } elseif ($g['backup_days'] > $backupMaxDays) {
                $problems[] = ['key' => "old-backup:{$g['vmid']}", 'text' => "{$g['vmid']} {$g['name']}'s newest backup is {$g['backup_days']} days old"];
            }
        }
        unset($g);

        foreach ($s['zfs']['pools'] ?? [] as $pool) {
            if ($pool['health'] !== 'ONLINE') {
                $problems[] = ['key' => "zfs:{$pool['name']}", 'text' => "ZFS pool {$pool['name']} is {$pool['health']}"];
            }
        }
        foreach ($s['storage'] as $st) {
            if (! $st['active']) {
                $problems[] = ['key' => "storage:{$st['name']}", 'text' => "Storage {$st['name']} is unavailable"];
            } elseif ($st['total'] && $st['used'] / $st['total'] > 0.9) {
                $problems[] = ['key' => "full:{$st['name']}", 'text' => "Storage {$st['name']} is ".round($st['used'] / $st['total'] * 100).'% full'];
            }
        }
        foreach ($s['timers'] as $t) {
            if ($t['enabled'] && $t['result'] && $t['result'] !== 'success') {
                $problems[] = ['key' => "timer:{$t['name']}", 'text' => "{$t['name']} last run failed ({$t['result']})"];
            }
        }
        foreach ($s['failed_units'] as $u) {
            $problems[] = ['key' => "unit:{$u}", 'text' => "{$u} has failed"];
        }

        return [
            'configured' => true,
            'node' => $s['node'],
            'version' => preg_replace('#^pve-manager/([\d.]+).*$#', '$1', (string) $s['version']),
            'uptime' => $s['uptime'],
            'cpu' => (float) $s['cpu'],
            'cpus' => $s['cpus'],
            'mem' => $s['mem'],
            'maxmem' => $s['maxmem'],
            'guests' => $s['guests'],
            'storage' => $s['storage'],
            'zfs' => $s['zfs'],
            'timers' => $s['timers'],
            'failed_units' => $s['failed_units'],
            'problems' => $problems,
            'checked_at' => CarbonImmutable::createFromTimestamp($now)->toIso8601String(),
        ];
    }
}
