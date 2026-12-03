<?php

namespace App\Plugins\Google;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleApi
{
    public function __construct(private readonly GoogleAuth $auth) {}

    public function get(string $url, array $query = []): array
    {
        $res = Http::withToken($this->auth->accessToken())->timeout(10)->get($url, $query);
        if ($res->failed()) {
            throw new RuntimeException('Google API: '.($res->json('error.message') ?? $res->status()));
        }

        return $res->json();
    }

    /**
     * Several GETs in parallel. Failed ones come back as null.
     *
     * @param  array<string|int, array{0: string, 1?: array}>  $requests
     */
    public function getMany(array $requests): array
    {
        $token = $this->auth->accessToken();
        $responses = Http::pool(fn (Pool $pool) => collect($requests)
            // An empty query array would wipe a query string already in the URL.
            ->map(fn ($r, $k) => empty($r[1])
                ? $pool->as((string) $k)->withToken($token)->timeout(10)->get($r[0])
                : $pool->as((string) $k)->withToken($token)->timeout(10)->get($r[0], $r[1]))
            ->all());

        return collect($responses)->map(fn ($r) => ($r instanceof \Illuminate\Http\Client\Response && $r->successful()) ? $r->json() : null)->all();
    }
}
