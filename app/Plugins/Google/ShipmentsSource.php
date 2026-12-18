<?php

namespace App\Plugins\Google;

use App\Muster\Project;
use App\Muster\Sources\Source;
use Carbon\CarbonImmutable;

/**
 * Packages on their way, read from shipping mail in Gmail (read-only):
 * status, delivery date, carrier and tracking number. `query:` replaces the
 * Gmail search. The overview's "Coming up" shows the same packages on their
 * delivery days.
 */
class ShipmentsSource implements Source
{
    public function __construct(private readonly GoogleAuth $auth, private readonly GmailShipments $shipments) {}

    public static function type(): string
    {
        return 'shipments';
    }

    public function title(array $options): string
    {
        return 'Packages';
    }

    public function snapshot(Project $project, array $options): array
    {
        if (! $this->auth->connected()) {
            return ['connected' => false, 'configured' => $this->auth->clientConfigured()];
        }
        if (! $this->shipments->available()) {
            return ['connected' => true, 'missing_scope' => true];
        }

        return [
            'connected' => true,
            'shipments' => $this->shipments->current($options['query'] ?? null),
            'today' => CarbonImmutable::now(config('muster.timezone'))->toDateString(),
        ];
    }
}
