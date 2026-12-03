<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Is it up? One HTTP GET per endpoint, in parallel, cached for `cache_seconds`.
 * Any HTTP answer counts as up (a login page's 401 still means the service runs).
 *
 *   type: endpoints
 *   endpoints:
 *     - { name: Proxmox, url: "https://pve.home.arpa:8006" }   # self-signed certs are accepted
 */
class EndpointsSource implements Source
{
    public static function type(): string
    {
        return 'endpoints';
    }

    public function title(array $options): string
    {
        return 'Services';
    }

    public function snapshot(Project $project, array $options): array
    {
        $endpoints = array_values(array_filter((array) ($options['endpoints'] ?? []), fn ($e) => ! empty($e['url'])));
        if (! $endpoints) {
            throw new RuntimeException('endpoints widget needs a list of `endpoints:` with `url:`');
        }
        $timeout = (float) ($options['timeout'] ?? 3);
        $key = 'endpoints:'.md5(serialize($endpoints));

        $results = Cache::remember($key, (int) ($options['cache_seconds'] ?? 60), function () use ($endpoints, $timeout) {
            $started = microtime(true);
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($e) => $pool->withOptions(['verify' => false, 'allow_redirects' => false])
                    ->connectTimeout($timeout)->timeout($timeout)->get($e['url']),
                $endpoints,
            ));

            return array_map(function ($e, $i) use ($responses, $started) {
                $r = $responses[$i] ?? null;
                $up = $r !== null && ! $r instanceof \Throwable;

                return [
                    'name' => $e['name'] ?? $e['url'],
                    'url' => $e['url'],
                    'up' => $up,
                    'code' => $up ? $r->status() : null,
                    'ms' => $up ? (int) round(($r->handlerStats()['total_time'] ?? (microtime(true) - $started)) * 1000) : null,
                    'error' => $up ? null : ($r instanceof ConnectionException ? 'No answer' : ($r instanceof \Throwable ? class_basename($r) : 'No answer')),
                ];
            }, $endpoints, array_keys($endpoints));
        });

        return [
            'endpoints' => $results,
            'up' => count(array_filter($results, fn ($r) => $r['up'])),
            'total' => count($results),
            'checked_at' => now()->toIso8601String(),
        ];
    }
}
