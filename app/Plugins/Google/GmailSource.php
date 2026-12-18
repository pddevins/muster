<?php

namespace App\Plugins\Google;

use App\Muster\Sources\Actionable;
use App\Muster\Sources\Source;
use App\Plugins\CareerOps\CareerLinks;
use App\Plugins\CareerOps\CareerOpsSource;
use App\Plugins\Plugins;
use App\Muster\Project;
use App\Muster\ProjectRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Read-only Gmail search, sorted into application signals: submitted, interview,
 * rejection. With `tracker:` (a career-ops checkout, needs the career-ops plugin) each message is matched to a
 * tracker row by company name (sender and subject only), and flagged when the
 * email and the tracker disagree. A flagged row can be updated to the
 * suggested state or any other tracker state, through career-ops' own
 * set-status.mjs. With `closed_label:` (a Gmail label name) a message carrying
 * that label counts as a rejection whatever its wording, since a rejection's
 * key sentence often falls past the end of Gmail's snippet.
 */
class GmailSource implements Actionable, Source
{
    public const DEFAULT_QUERY = 'newer_than:30d -category:promotions -category:social -from:me '
        .'(application OR applying OR interview OR "next steps" OR unfortunately OR "other candidates" OR "move forward" OR "moving forward" OR schedule)';

    /** First match wins, so rejection comes before submitted ("Thank you for applying... unfortunately"). */
    public const SIGNALS = [
        'rejection' => '/unfortunately|not (to )?(move|moving|proceed|proceeding) forward|other candidates|decided to (pursue|move forward with)|will not be (moving|proceeding)|position has been filled|no longer (being )?consider|not selected/i',
        'interview' => '/interview|schedul(e|ing) (a|an|your|some) (call|chat|conversation|screen|meeting|time to (talk|chat|speak|meet))|your availability|calendly\.com\/|goodtime|invitation:|phone screen|recruiter screen|next steps in (the|our) (process|hiring)|meet with (the|our) (team|hiring)|speak with (you|the hiring)/i',
        'submitted' => '/thank(s| you) for (applying|your application|your interest|submitting)|application (was )?(received|submitted)|received your (application|resume)|we.ve received|application confirmation/i',
    ];

    /**
     * Tracker statuses each signal is consistent with. Discarded is the
     * candidate's own decision, so mail that arrives after it (an interview
     * invite, a late confirmation) doesn't reopen the row.
     */
    public const CONSISTENT = [
        'rejection' => ['Rejected', 'Discarded'],
        'interview' => ['Interview', 'Responded', 'Offer', 'Rejected', 'Discarded'],
        'submitted' => ['Applied', 'Responded', 'Interview', 'Offer', 'Rejected', 'Discarded'],
    ];

    /** The tracker state a disagreeing email suggests. */
    public const SUGGEST = ['rejection' => 'Rejected', 'interview' => 'Interview', 'submitted' => 'Applied'];

    public function __construct(
        private readonly GoogleAuth $auth,
        private readonly GoogleApi $api,
        private readonly CareerLinks $links,
    ) {}

    public static function type(): string
    {
        return 'gmail';
    }

    public function title(array $options): string
    {
        return 'Inbox signals';
    }

    public function snapshot(Project $project, array $options): array
    {
        if (! $this->auth->connected()) {
            return ['connected' => false, 'configured' => $this->auth->clientConfigured()];
        }
        if (! in_array('https://www.googleapis.com/auth/gmail.readonly', $this->auth->scopes(), true)) {
            return ['connected' => true, 'missing_scope' => true];
        }

        $query = $options['query'] ?? self::DEFAULT_QUERY;
        $apps = ($root = $this->trackerRoot($options)) ? CareerOpsSource::applications($root) : [];

        $closed = $this->labelId($options['closed_label'] ?? null);

        $out = [];
        foreach ($this->fetch($query, min((int) ($options['max'] ?? 40), 100)) as $m) {
            $signal = $closed !== null && in_array($closed, $m['labels'] ?? [], true)
                ? 'rejection'
                : self::classify($m['subject'].' '.$m['snippet']);
            if ($signal === null) {
                continue;
            }
            $app = $this->match($m, $signal, $apps);
            $mismatch = $app !== null && ! in_array($app['status'], self::CONSISTENT[$signal], true);
            $out[] = $m + [
                'signal' => $signal,
                'sender' => trim(Str::before($m['from'], '<'), ' "') ?: $m['from'],
                'app' => $app,
                'mismatch' => $mismatch,
                'suggest' => $mismatch ? self::SUGGEST[$signal] : null,
                'gmail_url' => 'https://mail.google.com/mail/u/0/#all/'.$m['thread'],
            ];
        }

        return [
            'connected' => true,
            'messages' => $out,
            'counts' => collect($out)->countBy('signal')->all(),
            'mismatches' => collect($out)->where('mismatch', true)->count(),
            'can_fix' => $root !== null,
            'states' => array_keys(CareerOpsSource::STATES),
            'query' => $query,
        ];
    }

    /** Fetch matching messages' headers and snippets (cached). */
    public function fetch(string $query, int $max): array
    {
        // v2: entries carry label ids.
        return Cache::remember('gmail:v2:'.md5($query.$max), now()->addMinutes(config('muster.google.cache_minutes')), function () use ($query, $max) {
            $ids = $this->api->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', ['q' => $query, 'maxResults' => $max])['messages'] ?? [];
            $details = $this->api->getMany(collect($ids)->mapWithKeys(fn ($m) => [$m['id'] => [
                // Repeated keys, so the query is written by hand rather than from an array.
                "https://gmail.googleapis.com/gmail/v1/users/me/messages/{$m['id']}?format=metadata&metadataHeaders=From&metadataHeaders=Subject&metadataHeaders=Date",
            ]])->all());

            return collect($details)->filter()->map(function ($m) {
                $h = collect($m['payload']['headers'] ?? [])->mapWithKeys(fn ($x) => [strtolower($x['name']) => $x['value']]);

                return [
                    'id' => $m['id'],
                    'thread' => $m['threadId'] ?? $m['id'],
                    'from' => (string) $h->get('from', ''),
                    'subject' => (string) $h->get('subject', '(no subject)'),
                    'snippet' => html_entity_decode((string) ($m['snippet'] ?? ''), ENT_QUOTES),
                    'labels' => $m['labelIds'] ?? [],
                    'date' => isset($m['internalDate']) ? CarbonImmutable::createFromTimestampMs((int) $m['internalDate'])->setTimezone(config('muster.timezone'))->toIso8601String() : null,
                ];
            })->sortByDesc('date')->values()->all();
        });
    }

    /** The id of a user label, looked up by its full name ("Jobs/Closed"); null if there's no such label. */
    private function labelId(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }
        $labels = Cache::remember('gmail:labels', now()->addMinutes(config('muster.google.cache_minutes')),
            fn () => collect($this->api->get('https://gmail.googleapis.com/gmail/v1/users/me/labels')['labels'] ?? [])
                ->mapWithKeys(fn ($l) => [strtolower($l['name']) => $l['id']])->all());

        return $labels[strtolower($name)] ?? null;
    }

    public static function classify(string $text): ?string
    {
        foreach (self::SIGNALS as $name => $re) {
            if (preg_match($re, $text)) {
                return $name;
            }
        }

        return null;
    }

    public function act(Project $project, array $options, string $action, array $payload): string
    {
        if ($action !== 'set-status') {
            throw new RuntimeException("Unknown action {$action}");
        }
        $root = $this->trackerRoot($options) ?? throw new RuntimeException('This widget has no `tracker:` set.');

        // Re-derive the change from fresh data: the browser only says which message.
        $message = collect($this->snapshot($project, $options)['messages'] ?? [])->firstWhere('id', (string) ($payload['message'] ?? ''));
        if (! $message) {
            throw new RuntimeException('That email is no longer in the list. Refresh and try again.');
        }
        if (! $message['mismatch'] || ! $message['suggest']) {
            throw new RuntimeException("Tracker row #{$message['app']['id']} already agrees with this email.");
        }
        // The browser may pick any tracker state; the suggestion is only the default.
        $status = (string) ($payload['status'] ?? $message['suggest']);
        if (! array_key_exists($status, CareerOpsSource::STATES)) {
            throw new RuntimeException("{$status} isn't a tracker state.");
        }
        if ($status === $message['app']['status']) {
            throw new RuntimeException("Tracker row #{$message['app']['id']} is already {$status}.");
        }

        $date = CarbonImmutable::parse($message['date'])->toDateString();
        $subject = Str::limit($message['subject'], 90);
        $node = is_executable(config('muster.node')) ? config('muster.node') : 'node';

        $result = Process::path($root)->timeout(60)->run([
            $node, 'set-status.mjs', '--row', (string) $message['app']['id'], $status,
            '--source', 'reply-watch', '--on', $date,
            '--note', "{$date} email \"{$subject}\" from {$message['sender']} (set from Muster)",
            '--json',
        ]);

        $json = json_decode($result->output(), true);
        if (! $result->successful() || ! is_array($json)) {
            throw new RuntimeException('set-status.mjs refused: '.trim($result->errorOutput() ?: $result->output()));
        }

        return "#{$json['num']} {$json['company']}: {$json['oldStatus']} → {$json['newStatus']}";
    }

    /**
     * The tracker row this email is about (the snippet mentions too many
     * unrelated names to use). The sender decides when it names a tracked
     * company, by display name or domain. Otherwise the subject does, minus
     * job-title words: anything in parentheses, and company names that also
     * appear in another row's role ("Product Engineer (Laravel - Remote)" is
     * not mail from Laravel). When a company has several rows, prefer one that
     * already agrees with the email, then the newest.
     */
    private function match(array $message, string $signal, array $apps): ?array
    {
        $hits = $this->links->matches($message['from'], $apps) ?: $this->subjectMatches($message['subject'], $apps);
        if (! $hits) {
            return null;
        }
        $company = CareerLinks::companyKey($hits[0]['company']);
        $same = array_values(array_filter($hits, fn ($a) => CareerLinks::companyKey($a['company']) === $company));

        return collect($same)->first(fn ($a) => in_array($a['status'], self::CONSISTENT[$signal], true))
            ?? collect($same)->sortByDesc('id')->first();
    }

    private function subjectMatches(string $subject, array $apps): array
    {
        $subject = preg_replace('/\([^)]*\)|\[[^\]]*\]/', ' ', $subject);

        return array_values(array_filter($this->links->matches($subject, $apps), function ($hit) use ($apps) {
            $key = CareerLinks::companyKey($hit['company']);
            foreach ($apps as $a) {
                if (CareerLinks::companyKey($a['company']) !== $key && str_contains(' '.CareerLinks::norm($a['role'] ?? '').' ', " {$key} ")) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function trackerRoot(array $options): ?string
    {
        if (empty($options['tracker']) || ! Plugins::on('career-ops')) {
            return null;
        }
        $root = ProjectRegistry::expandPath((string) $options['tracker'], $options['path'] ?? null);

        return is_file("$root/data/applications.md") ? $root : null;
    }
}
