<?php

namespace App\Muster\Alerts;

/**
 * What the alert job saw last time, so it only speaks on changes. Kept in its
 * own file (not the cache) so "Clear caches" in Settings can't cause re-alerts.
 */
class AlertState
{
    private array $state;

    public function __construct(private readonly ?string $file = null)
    {
        $json = is_file($this->path()) ? json_decode((string) file_get_contents($this->path()), true) : null;
        $this->state = is_array($json) ? $json : [];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->state[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->state[$key] = $value;
    }

    public function save(): void
    {
        @mkdir(dirname($this->path()), 0700, true);
        file_put_contents($this->path().'.tmp', json_encode($this->state, JSON_PRETTY_PRINT));
        rename($this->path().'.tmp', $this->path());
    }

    private function path(): string
    {
        return $this->file ?? config('muster.ntfy.state_file');
    }
}
