<?php

namespace App\Muster\Alerts;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Publishes to ntfy as JSON (UTF-8 safe titles, unlike header publishing).
 */
class Ntfy
{
    public function configured(): bool
    {
        return (bool) config('muster.ntfy.topic');
    }

    /**
     * @param  int  $priority  1 (min) to 5 (max); 3 is default
     * @param  list<string>  $tags  ntfy tags; emoji shortcodes show as icons
     * @param  list<array{label: string, url: string}>  $links  shown as buttons
     */
    public function send(string $title, string $message, int $priority = 3, array $tags = [], ?string $click = null, array $links = []): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('NTFY_TOPIC is not set in .env');
        }

        $payload = array_filter([
            'topic' => config('muster.ntfy.topic'),
            'title' => $title,
            'message' => $message,
            'priority' => $priority,
            'tags' => $tags ?: null,
            'click' => $click,
            'actions' => array_map(fn ($l) => ['action' => 'view', 'label' => $l['label'], 'url' => $l['url'], 'clear' => true], array_slice($links, 0, 3)) ?: null,
        ], fn ($v) => $v !== null);

        $res = Http::timeout(15)->asJson()->post(config('muster.ntfy.server'), $payload);
        if ($res->failed()) {
            throw new RuntimeException('ntfy refused the message: '.$res->status().' '.$res->body());
        }
    }
}
