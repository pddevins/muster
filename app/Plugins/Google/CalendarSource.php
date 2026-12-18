<?php

namespace App\Plugins\Google;

use App\Muster\Sources\Source;
use App\Plugins\CareerOps\CareerLinks;
use App\Muster\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Upcoming Google Calendar events (read-only) across every calendar you've
 * selected in Google Calendar, or only those listed in `calendars:`.
 * Events that name a company with an open tracker row get a career-ops badge.
 * With `shipments: true`, packages from shipping mail (see GmailShipments)
 * show on their delivery days, and those with no day in view below.
 */
class CalendarSource implements Source
{
    public function __construct(
        private readonly GoogleAuth $auth,
        private readonly GoogleCalendar $calendar,
        private readonly CareerLinks $links,
        private readonly GmailShipments $shipments,
    ) {}

    public static function type(): string
    {
        return 'calendar';
    }

    public function title(array $options): string
    {
        return 'Calendar';
    }

    public function snapshot(Project $project, array $options): array
    {
        if (! $this->auth->connected()) {
            return ['connected' => false, 'configured' => $this->auth->clientConfigured()];
        }

        $tz = config('muster.timezone');
        $now = CarbonImmutable::now($tz);
        $events = $this->calendar->events((int) ($options['days'] ?? 7), $options['calendars'] ?? null);

        // Drop timed events that have already ended today.
        $events = array_values(array_filter($events, fn ($e) => $e['all_day'] || CarbonImmutable::parse($e['end']) >= $now));

        $open = array_values(array_filter($this->links->applications(), fn ($a) => in_array($a['status'], ['Applied', 'Responded', 'Interview', 'Offer'], true)));
        $careerSlug = $this->links->project()?->slug;
        foreach ($events as &$e) {
            $app = ($options['link_career'] ?? true) ? ($this->links->matches($e['text'], $open)[0] ?? null) : null;
            $e['career'] = $app ? $app + [
                'slug' => $careerSlug,
                // An interview on the calendar while the tracker still says Applied.
                'stale' => ! in_array($app['status'], CareerLinks::INTERVIEW_OK, true),
            ] : null;
            unset($e['text']);
        }
        unset($e);

        $days = collect($events)->groupBy(fn ($e) => CarbonImmutable::parse($e['start'])->setTimezone($tz)->toDateString())->all();

        // Packages are extra: a Gmail failure leaves the calendar standing.
        $packages = [];
        if (! empty($options['shipments']) && $this->shipments->available()) {
            try {
                $packages = $this->shipments->current();
            } catch (Throwable $e) {
                Log::warning('Shipments for the calendar failed', ['exception' => $e]);
            }
        }

        return ['connected' => true, 'events' => $events, 'days' => $days, 'today' => $now->toDateString(), 'packages' => $packages];
    }
}
