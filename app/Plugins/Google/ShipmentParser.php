<?php

namespace App\Plugins\Google;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Reads one email for a shipment: tracking number and carrier, order number,
 * status, estimated delivery date, origin and shop. Text in, array out, so the
 * layouts are tested without Gmail. Returns null for mail that isn't about a
 * shipment that has left the shop (order confirmations, password resets,
 * newsletters, USPS Informed Delivery digests).
 */
final class ShipmentParser
{
    /** Sender domains that are carriers rather than shops. */
    public const CARRIER_DOMAINS = [
        'fedex.com' => 'FedEx', 'ups.com' => 'UPS', 'usps.com' => 'USPS', 'dhl.com' => 'DHL',
        'ontrac.com' => 'OnTrac', 'lasership.com' => 'LaserShip',
    ];

    /** Words that name a carrier in front of "tracking number". */
    public const CARRIER_WORDS = [
        'fedex' => 'FedEx', 'ups' => 'UPS', 'usps' => 'USPS', 'dhl' => 'DHL', 'ontrac' => 'OnTrac',
        'lasership' => 'LaserShip', 'amazon' => 'Amazon',
    ];

    /**
     * Read from the subject and the start of the body only: footers talk about
     * "proof of delivery" and "delays" in general. First match wins; anything
     * else is on the way.
     */
    public const STATUSES = [
        'problem' => '/delivery exception|\bexception\b|\bdelayed\b|unable to deliver|delivery (was )?attempted|attempted delivery|missed (your )?delivery|return(ed|ing)? to sender|held at|action (is )?required/i',
        'out_for_delivery' => '/out for delivery/i',
        'delivered' => '/(?<!be )(?<!not been )\bdelivered\b/i',
    ];

    /** Phrases a delivery date follows. */
    private const ETA_CUES = '(?:estimated|expected|scheduled)\s+delivery(?:\s+date)?(?:\s+(?:on|by))?'
        .'|expects?\s+to\s+deliver\s+your\s+(?:package|shipment|order)\s+(?:on|by)'
        .'|arriv(?:es|ing|al)(?:\s+(?:by|on))?'
        .'|(?:will|should)\s+(?:arrive|be\s+delivered)(?:\s+(?:by|on))?'
        .'|get\s+it\s+by|delivery\s+by';

    private const WEEKDAY = '(monday|tuesday|wednesday|thursday|friday|saturday|sunday|mon|tues?|wed|thu(?:rs?)?|fri|sat|sun)\b\.?';

    private const MONTH = '(january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sept?|oct|nov|dec)\b\.?';

    /**
     * @param  array{id: string, thread?: string, from: string, subject: string, date: string, text: string}  $m
     * @return array{id: string, date: string, tracking: ?string, carrier: ?string, order: ?string, order_key: ?string, merchant: ?string, origin: ?string, status: string, eta: ?string, subject: string, gmail_url: string}|null
     */
    public static function parse(array $m): ?array
    {
        $from = $m['from'];
        $email = strtolower(preg_match('/<([^>]+)>/', $from, $x) ? $x[1] : trim($from));
        $host = Str::after($email, '@');
        if (str_contains($email, 'informeddelivery') || preg_match('/daily digest/i', $m['subject'])) {
            return null;
        }
        $carrierSender = self::carrierForHost($host);

        $text = $m['subject']."\n".$m['text'];
        $head = $m['subject']."\n".mb_substr($m['text'], 0, 400);

        [$tracking, $carrier] = self::tracking($text, $carrierSender) ?? [null, null];
        $order = self::order($text);
        // An order confirmation promises a shipment later ("we'll let you know when it's on the way").
        $shipped = preg_match('/shipped|on (its|the) way|out for delivery|delivered|arriving|in transit/i', $head)
            && ! preg_match('/(let you know|notify you|email you) when|thanks? (you )?for your (\w+ )?order|order (is |has been )?(confirmed|received|placed)|being prepared/i', $head);
        if ($tracking === null && ($order === null || ! $shipped)) {
            return null;
        }

        $date = CarbonImmutable::parse($m['date'])->setTimezone(config('muster.timezone'));
        $status = 'on_the_way';
        foreach (self::STATUSES as $name => $re) {
            if (preg_match($re, $head)) {
                $status = $name;
                break;
            }
        }

        $origin = null;
        if ($carrierSender && preg_match('/^\s*From\s*\n\s*([A-Z][A-Za-z .\'-]+,\s*[A-Z]{2})\b/m', $m['text'], $x)) {
            $origin = $x[1];
        }
        $name = trim(Str::before($from, '<'), " \"'");

        return [
            'id' => $m['id'],
            'date' => $date->toIso8601String(),
            'tracking' => $tracking,
            'carrier' => $carrier ?? $carrierSender ?? ($tracking ? self::carrierForNumber($tracking) : null),
            'order' => $order,
            'order_key' => $order ? "order:{$host}:{$order}" : null,
            'merchant' => $carrierSender ? null : ($name !== '' && ! str_contains($name, '@') ? $name : $host),
            'origin' => $origin,
            'status' => $status,
            'eta' => $status === 'delivered' ? null : self::eta($text, $date)?->toDateString(),
            'subject' => $m['subject'],
            'gmail_url' => 'https://mail.google.com/mail/u/0/#all/'.($m['thread'] ?? $m['id']),
        ];
    }

    /**
     * The tracking number and the carrier the email names for it. A labeled
     * number ("FedEx tracking number 1234…", "Tracking ID") wins; bare numbers
     * count only in a carrier's own mail, since 12 digits alone match too much.
     *
     * @return array{0: string, 1: ?string}|null
     */
    public static function tracking(string $text, ?string $carrierSender = null): ?array
    {
        preg_match_all('/(?:\b([A-Za-z]{3,12})\s+)?\btracking\s*(?:number|no\.?|#|id)\s*[:#]?\s*([A-Z0-9]{8,35})\b/i', $text, $all, PREG_SET_ORDER);
        foreach ($all as $x) {
            if (preg_match_all('/\d/', $x[2]) >= 6) {
                return [strtoupper($x[2]), self::carrierWord($x[1])];
            }
        }
        if (preg_match('/\btrack\s+(?:your\s+)?(?:package|shipment)\s*:\s*([A-Z0-9]{8,35})\b/i', $text, $x) && preg_match_all('/\d/', $x[1]) >= 6) {
            return [strtoupper($x[1]), null];
        }
        if (preg_match('/\b1Z[0-9A-Z]{16}\b/', $text, $x)) {
            return [$x[0], 'UPS'];
        }
        if ($carrierSender === 'FedEx' && preg_match('/\b(\d{15}|\d{12})\b/', $text, $x)) {
            return [$x[1], 'FedEx'];
        }
        if ($carrierSender === 'USPS' && preg_match('/\b(9[1-5]\d{18,20})\b/', $text, $x)) {
            return [$x[1], 'USPS'];
        }

        return null;
    }

    public static function order(string $text): ?string
    {
        preg_match_all('/\border\s*(?:number|no\.?|id)?\s*[:#]?\s*#?\s*([A-Z0-9][A-Z0-9-]{2,30})\b/i', $text, $all);
        foreach ($all[1] as $o) {
            if (preg_match('/\d/', $o)) {
                return strtoupper($o);
            }
        }

        return null;
    }

    /** The first delivery date the email states, read relative to the day it was sent. */
    public static function eta(string $text, CarbonImmutable $sent): ?CarbonImmutable
    {
        preg_match_all('/\b(?:'.self::ETA_CUES.')\b\s*:?\s*([^\n]{0,60}(?:\n[^\n]{0,20})?)/i', $text, $all);
        foreach ($all[1] as $chunk) {
            if ($d = self::date($chunk, $sent)) {
                return $d;
            }
        }

        return null;
    }

    /**
     * A date at the start of $chunk: "Mon, 12/21/2026", "Friday, December 18,
     * 2026", "Sun, Dec 20", "18\nDec", "Tuesday", "today", "tomorrow". A date
     * with no year is the next one on or after a month before $sent; a lone
     * weekday is the next one on or after $sent. Dates far from $sent are
     * rejected as misreads.
     */
    public static function date(string $chunk, CarbonImmutable $sent): ?CarbonImmutable
    {
        $day = $sent->startOfDay();
        $c = preg_replace('/^(?:(?:by|on|the|before)\s+)+/i', '', ltrim($chunk, " \t\n:,-"));
        $wd = '(?:'.preg_replace('/^\(/', '(?:', self::WEEKDAY).',?\s+)?';
        $mon = self::MONTH;
        $month = $dom = $year = null;

        if (preg_match('/^today\b/i', $c)) {
            return $day;
        }
        if (preg_match('/^tomorrow\b/i', $c)) {
            return $day->addDay();
        }
        if (preg_match("/^{$wd}{$mon}\s+(\d{1,2})(?:st|nd|rd|th)?\b(?:,?\s+(\d{4}))?/i", $c, $x)) {
            [$month, $dom, $year] = [self::monthNumber($x[1]), (int) $x[2], $x[3] ?? null];
        } elseif (preg_match("/^{$wd}(\d{1,2})\/(\d{1,2})(?:\/(\d{4}|\d{2}))?\b/i", $c, $x)) {
            [$month, $dom, $year] = [(int) $x[1], (int) $x[2], $x[3] ?? null];
        } elseif (preg_match("/^{$wd}(\d{1,2})(?:st|nd|rd|th)?\s+{$mon}(?:\s+(\d{4}))?/i", $c, $x)) {
            [$month, $dom, $year] = [self::monthNumber($x[2]), (int) $x[1], $x[3] ?? null];
        } elseif (preg_match('/^'.self::WEEKDAY.'/i', $c, $x)) {
            $target = array_search(substr(strtolower($x[1]), 0, 3), ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], true);

            return $day->addDays(($target - $day->dayOfWeek + 7) % 7);
        } else {
            return null;
        }

        if ($year !== null && strlen($year) === 2) {
            $year = '20'.$year;
        }
        if (! checkdate($month, $dom, (int) ($year ?? $day->year))) {
            return null;
        }
        $d = CarbonImmutable::create((int) ($year ?? $day->year), $month, $dom, 0, 0, 0, $day->getTimezone());
        if ($year === null && $d < $day->subDays(30)) {
            $d = $d->addYear();
        }

        return $d >= $day->subDays(10) && $d <= $day->addDays(150) ? $d : null;
    }

    public static function carrierForHost(string $host): ?string
    {
        foreach (self::CARRIER_DOMAINS as $domain => $name) {
            if ($host === $domain || str_ends_with($host, ".{$domain}")) {
                return $name;
            }
        }

        return null;
    }

    public static function carrierForNumber(string $n): ?string
    {
        return match (true) {
            (bool) preg_match('/^1Z[0-9A-Z]{16}$/', $n) => 'UPS',
            (bool) preg_match('/^9[1-5]\d{20,21}$/', $n) => 'USPS',
            (bool) preg_match('/^(\d{12}|\d{15})$/', $n) => 'FedEx',
            default => null,
        };
    }

    /** "Fedex" is FedEx; a capitalized unknown word ("YANWEN") is a carrier too; "Your" isn't. */
    private static function carrierWord(string $word): ?string
    {
        if ($word === '') {
            return null;
        }

        return self::CARRIER_WORDS[strtolower($word)] ?? (strtoupper($word) === $word ? ucfirst(strtolower($word)) : null);
    }

    private static function monthNumber(string $m): int
    {
        return array_search(substr(strtolower($m), 0, 3), ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
    }
}
