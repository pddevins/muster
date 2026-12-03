<?php

namespace App\Plugins\CareerOps;

use App\Muster\Sources\Source;
use App\Plugins\Google\GoogleCalendar;
use App\Muster\Markdown;
use App\Muster\Project;
use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

/**
 * Reads a career-ops checkout: data/applications.md (tracker), data/shortlist.md,
 * data/active-interviews.md and data/status-log.tsv. Read-only.
 */
class CareerOpsSource implements Source
{
    /** Tracker states in lifecycle order, with the funnel group each belongs to. */
    public const STATES = [
        'Evaluated' => 'open', 'Applied' => 'live', 'Responded' => 'live', 'Interview' => 'live',
        'Offer' => 'live', 'Rejected' => 'closed', 'Discarded' => 'closed', 'SKIP' => 'closed',
    ];

    private const ENDED_ROUND = '/reject|cancel|withdr|closed|declin|discard|ghost|^-+$/i';

    /** How far ahead to look on the calendar for interviews. */
    private const CALENDAR_DAYS = 45;

    public function __construct(private readonly GoogleCalendar $calendar) {}

    public static function type(): string
    {
        return 'career-ops';
    }

    public function title(array $options): string
    {
        return 'Job search';
    }

    public function snapshot(Project $project, array $options): array
    {
        $root = $options['path'] ?? null;
        if (! $root || ! is_file("$root/data/applications.md")) {
            throw new RuntimeException("No career-ops tracker at {$root}/data/applications.md");
        }

        $apps = self::applications($root);
        $byId = collect($apps)->keyBy('id');
        $now = CarbonImmutable::now(config('muster.timezone'));

        $counts = array_fill_keys(array_keys(self::STATES), 0);
        foreach ($apps as $a) {
            $counts[$a['status']] = ($counts[$a['status']] ?? 0) + 1;
        }

        $log = $this->statusLog($root);
        $appliedDates = collect($log)->where('to', 'Applied')->pluck('date');

        // Applications submitted per week, last 8 weeks, oldest first.
        $weeks = [];
        for ($w = 7; $w >= 0; $w--) {
            $start = $now->startOfWeek()->subWeeks($w);
            $end = $start->addWeek();
            $weeks[] = [
                'label' => $start->format('M j'),
                'count' => $appliedDates->filter(fn ($d) => $d >= $start->toDateString() && $d < $end->toDateString())->count(),
            ];
        }

        // Reverse first so same-day entries keep newest-written on top (the sort is stable).
        $recent = collect($log)->reverse()->sortByDesc('date')->take((int) ($options['recent_rows'] ?? 8))
            ->map(fn ($e) => $e + [
                'company' => $byId[$e['id']]['company'] ?? '#'.$e['id'],
                'role' => $byId[$e['id']]['role'] ?? '',
            ])->values()->all();

        $interviews = $this->interviews($root, $apps);
        $calendar = $this->calendarCheck($interviews, $apps, $now);
        if (isset($calendar['interviews'])) {
            $interviews = $calendar['interviews'];
            unset($calendar['interviews']);
        }

        return [
            'counts' => $counts,
            'total' => count($apps),
            'live' => collect($apps)->filter(fn ($a) => (self::STATES[$a['status']] ?? null) === 'live')->count(),
            'applied_7d' => $appliedDates->filter(fn ($d) => $d >= $now->subDays(7)->toDateString())->count(),
            'applied_30d' => $appliedDates->filter(fn ($d) => $d >= $now->subDays(30)->toDateString())->count(),
            'weeks' => $weeks,
            'shortlist' => $this->shortlist($root, (int) ($options['shortlist_rows'] ?? 5)),
            'interviews' => $interviews,
            'calendar' => $calendar,
            'recent' => $recent,
        ];
    }

    /**
     * Every tracker row, normalized.
     *
     * @return list<array{id: int, date: string, company: string, role: string, score: ?float, status: string, report: ?string}>
     */
    public static function applications(string $root): array
    {
        $md = file_get_contents("$root/data/applications.md");
        $table = collect(Markdown::tables($md))->first(fn ($t) => in_array('Status', $t['headers'], true) && in_array('Company', $t['headers'], true));
        if (! $table) {
            throw new RuntimeException('applications.md has no tracker table');
        }

        $canonical = array_combine(array_map('strtolower', array_keys(self::STATES)), array_keys(self::STATES));
        $out = [];
        foreach ($table['rows'] as $row) {
            $id = (int) Markdown::plain($row['#'] ?? '');
            if ($id <= 0) {
                continue;
            }
            $status = Markdown::plain($row['Status'] ?? '');
            $report = Markdown::linkTarget($row['Report'] ?? '');
            $out[] = [
                'id' => $id,
                'date' => Markdown::plain($row['Date'] ?? ''),
                'company' => Markdown::plain($row['Company'] ?? ''),
                'role' => Markdown::plain($row['Role'] ?? ''),
                'score' => preg_match('/([\d.]+)\s*\/\s*5/', $row['Score'] ?? '', $m) ? (float) $m[1] : null,
                'status' => $canonical[strtolower($status)] ?? $status,
                'report' => $report ? self::relativeToRoot($report) : null,
            ];
        }

        return $out;
    }

    /** @return list<array{id: int, date: string, from: string, to: string, source: string}> */
    private function statusLog(string $root): array
    {
        $file = "$root/data/status-log.tsv";
        if (! is_file($file)) {
            return [];
        }
        $out = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $c = explode("\t", $line);
            if (count($c) < 4 || ! ctype_digit($c[0])) {
                continue;
            }
            $out[] = ['id' => (int) $c[0], 'date' => $c[1], 'from' => $c[2], 'to' => $c[3], 'source' => $c[4] ?? ''];
        }

        return $out;
    }

    private function shortlist(string $root, int $limit): array
    {
        $file = "$root/data/shortlist.md";
        if (! is_file($file)) {
            return ['rebuilt' => null, 'open' => 0, 'rows' => []];
        }
        $md = file_get_contents($file);
        $table = Markdown::tableUnder($md, '/^Open\b/i');
        preg_match('/rebuilt (\d{4}-\d{2}-\d{2})/', strtok($md, "\n"), $m);

        $rows = collect($table['rows'] ?? [])->map(fn ($r) => [
            'rank' => Markdown::plain($r['Rank'] ?? ''),
            'id' => (int) Markdown::plain($r['#'] ?? ''),
            'company' => Markdown::plain($r['Company'] ?? ''),
            'role' => Markdown::plain($r['Role'] ?? ''),
            'score' => Markdown::plain($r['Score'] ?? ''),
            'comp' => Markdown::plain($r['Comp (advertised)'] ?? $r['Comp'] ?? ''),
            'report' => ($l = Markdown::linkTarget($r['#'] ?? '')) ? self::relativeToRoot($l) : null,
        ]);

        return ['rebuilt' => $m[1] ?? null, 'open' => $rows->count(), 'rows' => $rows->take($limit)->all()];
    }

    /** Interview rounds whose process hasn't ended, soonest first. */
    private function interviews(string $root, array $apps): array
    {
        $file = "$root/data/active-interviews.md";
        $rows = [];
        if (is_file($file)) {
            $table = collect(Markdown::tables(file_get_contents($file)))->first(fn ($t) => in_array('Round', $t['headers'], true));
            foreach ($table['rows'] ?? [] as $r) {
                $status = Markdown::plain($r['Status'] ?? '');
                if ($status === '' || preg_match(self::ENDED_ROUND, $status)) {
                    continue;
                }
                $rows[] = [
                    'company' => Markdown::plain($r['Company'] ?? ''),
                    'role' => Markdown::plain($r['Role'] ?? ''),
                    'round' => Markdown::plain($r['Round'] ?? ''),
                    'when' => Markdown::plain($r['Date/Time'] ?? ''),
                    'status' => $status,
                ];
            }
        }

        // Tracker rows in Interview with no round logged still count as in flight.
        $logged = collect($rows)->pluck('company')->map(fn ($c) => strtolower($c));
        foreach ($apps as $a) {
            if ($a['status'] === 'Interview' && ! $logged->contains(strtolower($a['company']))) {
                $rows[] = ['company' => $a['company'], 'role' => $a['role'], 'round' => 'Not logged yet', 'when' => '', 'status' => 'Interview'];
            }
        }

        return $rows;
    }

    /**
     * Cross-check interviews against Google Calendar, both ways:
     *  - each upcoming round with a date: is there an event that day naming the company?
     *  - each upcoming event naming an open tracker company: is it logged as a round?
     */
    private function calendarCheck(array $interviews, array $apps, CarbonImmutable $now): array
    {
        if (! $this->calendar->available()) {
            return ['connected' => false];
        }

        try {
            $events = $this->calendar->events(self::CALENDAR_DAYS);
        } catch (Throwable $e) {
            return ['connected' => true, 'error' => $e->getMessage()];
        }

        $today = $now->toDateString();
        $mentions = fn (array $event, string $company) => str_contains(' '.CareerLinks::norm($event['text']).' ', ' '.CareerLinks::companyKey($company).' ');

        foreach ($interviews as &$iv) {
            // "TBD (availability submitted 2026-12-01)" has a date that isn't the interview's.
            $iv['date'] = ! preg_match('/^\W*TBD/i', $iv['when']) && preg_match('/(\d{4}-\d{2}-\d{2})/', $iv['when'], $m) ? $m[1] : null;
            $iv['event'] = null;
            $iv['on_calendar'] = null; // unknown: no date yet, or in the past
            if ($iv['date'] && $iv['date'] >= $today) {
                $hit = collect($events)->first(fn ($e) => substr($e['start'], 0, 10) === $iv['date'] && $mentions($e, $iv['company']));
                $iv['on_calendar'] = (bool) $hit;
                $iv['event'] = $hit ? ['title' => $hit['title'], 'start' => $hit['start'], 'link' => $hit['link']] : null;
            }
        }
        unset($iv);

        $open = array_values(array_filter($apps, fn ($a) => in_array($a['status'], ['Applied', 'Responded', 'Interview', 'Offer'], true)));
        $logged = collect($interviews)->map(fn ($iv) => CareerLinks::companyKey($iv['company']))->all();
        $unlogged = [];
        foreach ($events as $e) {
            foreach ($open as $a) {
                if ($mentions($e, $a['company']) && strlen(CareerLinks::companyKey($a['company'])) >= 3) {
                    if (! in_array(CareerLinks::companyKey($a['company']), $logged, true)) {
                        $unlogged[] = ['title' => $e['title'], 'start' => $e['start'], 'link' => $e['link'], 'id' => $a['id'], 'company' => $a['company'], 'status' => $a['status']];
                    }
                    break;
                }
            }
        }

        return ['connected' => true, 'days' => self::CALENDAR_DAYS, 'interviews' => $interviews, 'unlogged' => $unlogged];
    }

    /** Report links are written relative to data/; make them relative to the checkout root. */
    private static function relativeToRoot(string $link): string
    {
        return preg_replace('#^(\.\./)+#', '', $link);
    }
}
