<?php

namespace App\Plugins\Google;

use App\Plugins\Plugins;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Packages on their way, read from shipping mail in Gmail (read-only). Each
 * email is parsed once by ShipmentParser and the result cached by message id;
 * emails about the same tracking number or order merge into one package, and
 * the newest email sets its status. Shared by the shipments widget, the
 * overview's "Coming up", the alerts and the digest.
 */
class GmailShipments
{
    /** Carrier mail, plus shop mail that reads like a shipping notice. The parser decides. */
    public const DEFAULT_QUERY = 'newer_than:30d -from:me -category:promotions -category:social '
        .'(from:fedex.com OR from:ups.com OR from:usps.com OR from:dhl.com OR "tracking number" OR "tracking ID" OR "tracking #" '
        .'OR "out for delivery" OR "has shipped" OR "on its way" OR "on the way" OR "was delivered" OR "been delivered" '
        .'OR arriving OR "expected delivery" OR "estimated delivery")';

    public const STATUS_LABELS = [
        'on_the_way' => 'On the way',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
        'problem' => 'Delivery problem',
    ];

    private const TRACK_URLS = [
        'FedEx' => 'https://www.fedex.com/fedextrack/?trknbr=',
        'UPS' => 'https://www.ups.com/track?tracknum=',
        'USPS' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=',
        'DHL' => 'https://www.dhl.com/us-en/home/tracking/tracking-express.html?tracking-id=',
    ];

    public function __construct(private readonly GoogleAuth $auth, private readonly GoogleApi $api) {}

    public function available(): bool
    {
        return Plugins::on('google') && $this->auth->connected()
            && in_array('https://www.googleapis.com/auth/gmail.readonly', $this->auth->scopes(), true);
    }

    /** Packages worth showing today: undelivered and recent, or delivered today. */
    public function current(?string $query = null): array
    {
        return self::visible(self::merge($this->records($query ?: self::DEFAULT_QUERY)), CarbonImmutable::now(config('muster.timezone')));
    }

    /** One parsed record per shipping email that matches $query. */
    public function records(string $query): array
    {
        $ids = Cache::remember('ship:list:'.md5($query), now()->addMinutes(config('muster.google.cache_minutes')),
            fn () => array_column($this->api->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', ['q' => $query, 'maxResults' => 40])['messages'] ?? [], 'id'));

        $out = [];
        $missing = [];
        foreach ($ids as $id) {
            // A message never changes, so its parse is kept; false marks mail that isn't a shipment.
            $hit = Cache::get("ship:msg:v2:{$id}", 'missing');
            if ($hit === 'missing') {
                $missing[] = $id;
            } elseif ($hit) {
                $out[] = $hit;
            }
        }
        if ($missing) {
            $full = $this->api->getMany(collect($missing)->mapWithKeys(fn ($id) => [$id => ["https://gmail.googleapis.com/gmail/v1/users/me/messages/{$id}?format=full"]])->all());
            foreach ($full as $id => $m) {
                if ($m === null) {
                    continue; // tried again next time
                }
                $record = ShipmentParser::parse(self::message($m));
                Cache::put("ship:msg:v2:{$id}", $record ?? false, now()->addDays(45));
                if ($record) {
                    $out[] = $record;
                }
            }
        }

        return $out;
    }

    /**
     * Group records into packages by tracking number. An email with only an
     * order number joins that order's package when the order has one, is
     * dropped when the order split into several (it can't say which), and is
     * its own package when no tracking number has turned up yet. Oldest
     * first, so the newest email sets the status and subject; a delivery date
     * survives later mail that doesn't repeat it, and a delivered package
     * stays delivered unless later mail reports a problem.
     */
    public static function merge(array $records): array
    {
        usort($records, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $tz = config('muster.timezone');
        $byOrder = [];
        foreach ($records as $r) {
            if ($r['tracking'] && $r['order_key']) {
                $byOrder[$r['order_key']][$r['tracking']] = true;
            }
        }

        $groups = [];
        foreach ($records as $r) {
            if ($r['tracking']) {
                $key = "trk:{$r['tracking']}";
            } else {
                $numbers = array_keys($byOrder[$r['order_key']] ?? []);
                if (count($numbers) > 1) {
                    continue;
                }
                $key = $numbers ? "trk:{$numbers[0]}" : $r['order_key'];
            }

            $s = $groups[$key] ?? ['key' => $key, 'tracking' => null, 'carrier' => null, 'merchant' => null, 'origin' => null,
                'order' => null, 'eta' => null, 'status' => null, 'delivered_on' => null, 'emails' => 0];
            foreach (['tracking', 'carrier', 'merchant', 'origin', 'order'] as $f) {
                $s[$f] ??= $r[$f];
            }
            $s['eta'] = $r['eta'] ?? $s['eta'];
            if (! ($s['status'] === 'delivered' && $r['status'] !== 'problem')) {
                $s['status'] = $r['status'];
            }
            if ($r['status'] === 'delivered') {
                $s['delivered_on'] = CarbonImmutable::parse($r['date'])->setTimezone($tz)->toDateString();
            }
            $s['updated'] = $r['date'];
            $s['subject'] = $r['subject'];
            $s['gmail_url'] = $r['gmail_url'];
            $s['message'] = $r['id'];
            $s['emails']++;
            $groups[$key] = $s;
        }

        return array_map(function ($s) {
            $s['label'] = $s['merchant'] ?? (($s['carrier'] ? "{$s['carrier']} package" : 'Package').($s['origin'] ? " from {$s['origin']}" : ''));
            $s['track_url'] = $s['tracking'] && isset(self::TRACK_URLS[$s['carrier'] ?? '']) ? self::TRACK_URLS[$s['carrier']].rawurlencode($s['tracking']) : null;

            return $s;
        }, array_values($groups));
    }

    /**
     * Drop what's done or gone quiet: delivered before today, a delivery date
     * more than 3 days past (it likely came without an email), or no date and
     * no mail in 14 days. A package past its date and not delivered is late.
     * Each keeps `day`, the date it belongs to on a calendar (null if none).
     * Problems first, then by date, then delivered.
     */
    public static function visible(array $shipments, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $out = [];
        foreach ($shipments as $s) {
            $delivered = $s['status'] === 'delivered';
            $keep = $delivered
                ? $s['delivered_on'] === $today
                : ($s['eta'] ? $s['eta'] >= $now->subDays(3)->toDateString()
                    : CarbonImmutable::parse($s['updated'])->setTimezone($now->getTimezone())->toDateString() >= $now->subDays(14)->toDateString());
            if (! $keep) {
                continue;
            }
            $s['late'] = ! $delivered && $s['eta'] !== null && $s['eta'] < $today;
            $s['day'] = $delivered ? $s['delivered_on'] : $s['eta'];
            $out[] = $s;
        }
        usort($out, fn ($a, $b) => [$a['status'] === 'delivered', $a['status'] !== 'problem', $a['eta'] ?? '9999', $b['updated']]
            <=> [$b['status'] === 'delivered', $b['status'] !== 'problem', $b['eta'] ?? '9999', $a['updated']]);

        return $out;
    }

    /** A Gmail API message (format=full) as headers plus plain body text. */
    public static function message(array $m): array
    {
        $h = collect($m['payload']['headers'] ?? [])->mapWithKeys(fn ($x) => [strtolower($x['name']) => $x['value']]);
        $bodies = self::bodies($m['payload'] ?? []);

        return [
            'id' => $m['id'],
            'thread' => $m['threadId'] ?? $m['id'],
            'from' => (string) $h->get('from', ''),
            'subject' => (string) $h->get('subject', ''),
            'date' => CarbonImmutable::createFromTimestampMs((int) ($m['internalDate'] ?? 0))->toIso8601String(),
            'text' => trim(($bodies['text/plain'] ?? '')."\n".self::htmlToText($bodies['text/html'] ?? '')),
        ];
    }

    /** One line per block, entities decoded, invisible padding characters gone. */
    public static function htmlToText(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $html = preg_replace('#<(style|head|script|title)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<(br|/p|/div|/tr|/td|/th|/li|/h[1-6]|/table)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{034F}\x{00AD}]/u', '', $text);
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);

        return implode("\n", array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
    }

    /** @return array<string, string> mime type => decoded body, first of each type */
    private static function bodies(array $part): array
    {
        $out = [];
        if (! empty($part['body']['data']) && in_array($part['mimeType'] ?? '', ['text/plain', 'text/html'], true)) {
            $out[$part['mimeType']] = base64_decode(strtr($part['body']['data'], '-_', '+/'));
        }
        foreach ($part['parts'] ?? [] as $child) {
            $out += self::bodies($child);
        }

        return $out;
    }
}
