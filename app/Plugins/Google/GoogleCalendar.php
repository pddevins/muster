<?php

namespace App\Plugins\Google;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Events from every calendar you have selected in Google Calendar, cached.
 * Shared by the calendar widget, the career-ops interview check and the digest.
 */
class GoogleCalendar
{
    public function __construct(private readonly GoogleAuth $auth, private readonly GoogleApi $api) {}

    public function available(): bool
    {
        return \App\Plugins\Plugins::on('google') && $this->auth->connected();
    }

    /**
     * Events from the start of today through the end of today + $days.
     *
     * @param  array|null  $calendars  calendar ids (or id => name); null = every selected calendar
     * @return list<array{title: string, start: string, end: string, all_day: bool, calendar: string, link: ?string, meet: ?string, text: string}>
     */
    public function events(int $days, ?array $calendars = null): array
    {
        $tz = config('muster.timezone');
        $key = 'gcal:'.md5(serialize([$days, $calendars, now($tz)->toDateString()]));

        return Cache::remember($key, now()->addMinutes(config('muster.google.cache_minutes')), function () use ($days, $calendars, $tz) {
            $calendars ??= collect($this->api->get('https://www.googleapis.com/calendar/v3/users/me/calendarList')['items'] ?? [])
                ->filter(fn ($c) => ($c['selected'] ?? false) || ($c['primary'] ?? false))
                ->mapWithKeys(fn ($c) => [$c['id'] => $c['summaryOverride'] ?? $c['summary'] ?? $c['id']])
                ->all();
            if (array_is_list($calendars)) {
                $calendars = array_combine($calendars, $calendars);
            }

            $now = CarbonImmutable::now($tz);
            $responses = $this->api->getMany(collect($calendars)->map(fn ($name, $id) => [
                'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($id).'/events',
                ['timeMin' => $now->startOfDay()->toRfc3339String(), 'timeMax' => $now->addDays($days)->endOfDay()->toRfc3339String(),
                    'singleEvents' => 'true', 'orderBy' => 'startTime', 'maxResults' => 100],
            ])->all());

            $out = [];
            foreach ($responses as $calId => $res) {
                foreach ($res['items'] ?? [] as $e) {
                    if (($e['status'] ?? '') === 'cancelled') {
                        continue;
                    }
                    $allDay = isset($e['start']['date']);
                    $start = CarbonImmutable::parse($e['start']['dateTime'] ?? $e['start']['date'], $tz)->setTimezone($tz);
                    $end = CarbonImmutable::parse($e['end']['dateTime'] ?? $e['end']['date'] ?? $start, $tz)->setTimezone($tz);
                    // Everything a company name might hide in, for matching against the tracker.
                    $text = implode(' ', array_filter([
                        $e['summary'] ?? '', $e['location'] ?? '',
                        mb_substr(strip_tags((string) ($e['description'] ?? '')), 0, 1500),
                        $e['organizer']['email'] ?? '', $e['organizer']['displayName'] ?? '',
                        ...array_map(fn ($a) => ($a['email'] ?? '').' '.($a['displayName'] ?? ''), $e['attendees'] ?? []),
                    ]));
                    $out[] = [
                        'title' => $e['summary'] ?? '(no title)',
                        'start' => $start->toIso8601String(),
                        'end' => $end->toIso8601String(),
                        'all_day' => $allDay,
                        'calendar' => $calendars[$calId] ?? $calId,
                        'link' => $e['htmlLink'] ?? null,
                        'meet' => $e['hangoutLink'] ?? collect($e['conferenceData']['entryPoints'] ?? [])->firstWhere('entryPointType', 'video')['uri'] ?? null,
                        'text' => $text,
                    ];
                }
            }
            usort($out, fn ($a, $b) => strcmp($a['start'], $b['start']));

            return $out;
        });
    }
}
