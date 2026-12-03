<?php

namespace App\Muster\Sources;

use App\Muster\Markdown;
use App\Muster\Project;
use App\Muster\ProjectRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Progress from a markdown file, and ticking items off from Muster.
 * Two formats, picked automatically:
 *
 *  - checkbox:       "- [ ] **Item.** detail"   done: "- [x] **Item.** (2026-12-02) detail"
 *                    (no bold title: the date goes at the end of the line)
 *  - strikethrough:  "4. **Item.** detail"       done: "4. ~~**Item.** detail~~ (done 2026-12-02)"
 *
 * Items group under the nearest "##"/"###" heading. "Target YYYY-MM-DD" sets a due date.
 * Writes change only the one line, atomically, and are logged to storage/app/private/task-log.jsonl.
 *
 *   type: checklist
 *   file: NEXT-STEPS.md            # or a glob, phases/*.md: one group per file, named by its "# " heading
 *   editable: true                 # default true; false hides the checkboxes
 *   reminder: "Tick the matching box in ROADMAP.md too."   # shown after a tick
 *   after: [node, scripts/build-tracker.mjs]   # run in the project folder after each change (no shell)
 *
 * With a glob, a file's front matter "status: done" or "planned" starts its group folded.
 */
class ChecklistSource implements Actionable, Source
{
    private const DATE = '\d{4}-\d{2}-\d{2}';

    public static function type(): string
    {
        return 'checklist';
    }

    public function title(array $options): string
    {
        return 'Checklist';
    }

    public function snapshot(Project $project, array $options): array
    {
        $files = $this->files($options);
        $multi = $this->isGlob($options);
        $today = CarbonImmutable::now(config('muster.timezone'))->toDateString();

        $sections = [];
        foreach ($files as $file) {
            $text = file_get_contents($file);
            $format = $this->format($text, $options);
            $rel = $this->relative($file, $options);
            $meta = $this->frontMatter($text);
            $heading = $meta['title'];
            $section = 'General';

            foreach (preg_split('/\r?\n/', $text) as $i => $line) {
                if ($multi && $heading === null && preg_match('/^#\s+(.*)$/', $line, $m)) {
                    $heading = Markdown::plain($m[1]);

                    continue;
                }
                if (preg_match('/^#{2,3}\s+(.*)$/', $line, $m)) {
                    $section = Markdown::plain($m[1]);

                    continue;
                }
                $item = $this->parseLine($line, $format);
                if (! $item) {
                    continue;
                }

                [$title, $detail] = $this->split($item['body']);
                preg_match('/Target ('.self::DATE.')/', $item['body'], $due);
                $due = $due[1] ?? null;
                [$doneOn, $note] = $item['done'] ? $this->doneStamp($item['body'], $format) : [null, null];

                $key = $multi ? $rel.'#'.$section : $section;
                $sections[$key] ??= [
                    'name' => $multi
                        ? ($heading ?? basename($file, '.md')).(in_array($section, ['Tasks', 'General'], true) ? '' : " · {$section}")
                        : $section,
                    'status' => $meta['status'],
                    'file' => $rel,
                    'items' => [],
                ];
                $sections[$key]['items'][] = [
                    'title' => $title,
                    'detail' => $detail,
                    'done' => $item['done'],
                    'done_on' => $doneOn,
                    'note' => $note,
                    'due' => $due,
                    'overdue' => ! $item['done'] && $due !== null && $due < $today,
                    'indent' => intdiv(strlen($item['indent']), 2),
                    'file' => $rel,
                    'line' => $i + 1,
                    'hash' => sha1($line),
                ];
            }
        }

        $items = collect($sections)->flatMap(fn ($s) => $s['items']);
        $done = $items->where('done', true)->count();
        $total = $items->count();

        return [
            'file' => $multi ? null : $files[0],
            'multi' => $multi,
            'editable' => ($options['editable'] ?? true) && collect($files)->every(fn ($f) => is_writable($f)),
            'today' => $today,
            'total' => $total,
            'done' => $done,
            'percent' => $total ? (int) round($done / $total * 100) : 0,
            // With several files, the next item comes from the active one when there is one.
            'next' => collect($sections)->where('status', 'active')->flatMap(fn ($s) => $s['items'])->firstWhere('done', false)
                ?? $items->firstWhere('done', false),
            'overdue' => $items->where('overdue', true)->count(),
            'sections' => collect($sections)->map(function ($section) {
                $done = collect($section['items'])->where('done', true)->count();
                $total = count($section['items']);

                return $section + [
                    'total' => $total,
                    'done' => $done,
                    'folded' => $done === $total || in_array($section['status'], ['done', 'planned'], true),
                ];
            })->values()->all(),
        ];
    }

    /**
     * action "toggle", payload: line, hash (identify the item as it was rendered),
     * done (the state wanted), date (YYYY-MM-DD, defaults to today), note (optional).
     */
    public function act(Project $project, array $options, string $action, array $payload): string
    {
        if ($action !== 'toggle') {
            throw new RuntimeException("Unknown action {$action}");
        }
        if (! ($options['editable'] ?? true)) {
            throw new RuntimeException('This checklist is read-only (editable: false).');
        }

        $file = $this->pick($options, (string) ($payload['file'] ?? ''));
        $raw = file_get_contents($file);
        $eol = str_contains($raw, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $raw);
        $format = $this->format($raw, $options);

        // Find the line the browser showed. If lines moved, accept a unique exact match elsewhere.
        $index = (int) ($payload['line'] ?? 0) - 1;
        $hash = (string) ($payload['hash'] ?? '');
        if (! isset($lines[$index]) || sha1($lines[$index]) !== $hash) {
            $hits = array_keys(array_filter($lines, fn ($l) => sha1($l) === $hash));
            if (count($hits) !== 1) {
                throw new RuntimeException(basename($file).' changed since this page loaded. It has been reloaded; try again.');
            }
            $index = $hits[0];
        }

        $before = $lines[$index];
        $item = $this->parseLine($before, $format) ?? throw new RuntimeException('That line is not a checklist item any more.');
        $wantDone = (bool) ($payload['done'] ?? ! $item['done']);
        if ($wantDone === $item['done']) {
            return 'Already '.($wantDone ? 'done' : 'open').'. Nothing changed.';
        }

        $date = (string) ($payload['date'] ?? '') ?: CarbonImmutable::now(config('muster.timezone'))->toDateString();
        if (! preg_match('/^'.self::DATE.'$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw new RuntimeException("Not a date: {$date}");
        }
        // One line, and nothing that would break the markdown this writes.
        $note = trim(preg_replace('/[\r\n()~\[\]`]+/', ' ', (string) ($payload['note'] ?? '')));
        $note = mb_substr(preg_replace('/\s+/', ' ', $note), 0, 120);

        $after = $wantDone
            ? $this->markDone($item, $format, $date, $note)
            : $this->markOpen($item, $format);

        $lines[$index] = $after;
        $this->write($file, implode($eol, $lines));
        $this->log($project, $file, $index + 1, $before, $after);

        [$title] = $this->split($item['body']);
        $msg = $wantDone
            ? "Done: {$title} (".CarbonImmutable::parse($date)->format('M j').($note !== '' ? ", {$note}" : '').')'
            : "Reopened: {$title}";
        $msg .= $this->runAfter($options);

        return $wantDone && ! empty($options['reminder']) ? $msg.'. '.$options['reminder'] : $msg;
    }

    /** @return array{indent: string, prefix: string, body: string, done: bool}|null */
    private function parseLine(string $line, string $format): ?array
    {
        if ($format === 'checkbox' && preg_match('/^(\s*)([-*] \[)([ xX])(\]\s+)(.*)$/', $line, $m)) {
            return ['indent' => $m[1], 'prefix' => $m[1].$m[2].'%s'.$m[4], 'body' => $m[5], 'done' => strtolower($m[3]) === 'x'];
        }
        if ($format === 'strikethrough' && preg_match('/^(\s*)(\d+\.\s+)(.*)$/', $line, $m)) {
            return ['indent' => $m[1], 'prefix' => $m[1].$m[2], 'body' => $m[3], 'done' => str_starts_with(ltrim($m[3]), '~~')];
        }

        return null;
    }

    private function markDone(array $item, string $format, string $date, string $note): string
    {
        $stamp = $date.($note !== '' ? ", {$note}" : '');
        $body = rtrim($item['body']);

        if ($format === 'strikethrough') {
            // Inner ~~ from a part done earlier would end the strikethrough early; its "(done ...)" note stays.
            $body = str_replace('~~', '', $body);

            return $item['prefix']."~~{$body}~~ (done {$stamp})";
        }

        // Checkbox: after a leading **bold title**, else at the end of the line.
        $body = preg_match('/^(\*\*.+?\*\*)(.*)$/', $body, $m)
            ? $m[1]." ({$stamp})".($m[2] !== '' ? ' '.ltrim($m[2]) : '')
            : "{$body} ({$stamp})";

        return sprintf($item['prefix'], 'x').$body;
    }

    private function markOpen(array $item, string $format): string
    {
        $body = $item['body'];

        if ($format === 'strikethrough') {
            if (! preg_match('/^~~(.*)~~ \(done '.self::DATE.'[^)]*\)(.*)$/', $body, $m)) {
                throw new RuntimeException("This item wasn't marked done in the usual way, so it's safer to reopen it by hand in the file.");
            }

            return $item['prefix'].$m[1].$m[2];
        }

        // Checkbox: drop the date stamp after the bold title, or at the end of the line.
        $body = preg_match('/^(\*\*.+?\*\*) \('.self::DATE.'[^)]*\)(.*)$/', $body, $m)
            ? $m[1].$m[2]
            : preg_replace('/ \('.self::DATE.'[^)]*\)\s*$/', '', $body);

        return sprintf($item['prefix'], ' ').$body;
    }

    /** [date, note] from a done item's stamp, if it has one. */
    private function doneStamp(string $body, string $format): array
    {
        $re = $format === 'strikethrough'
            ? '/\(done ('.self::DATE.')(?:, ([^)]*))?\)/'
            : '/^(?:\*\*.+?\*\* )?.*?\(('.self::DATE.')(?:, ([^)]*))?\)/';

        if ($format === 'strikethrough') {
            // The last stamp is the item's own; earlier ones belong to parts done before.
            return preg_match_all($re, $body, $m, PREG_SET_ORDER) ? [end($m)[1], end($m)[2] ?? null] : [null, null];
        }

        return preg_match($re, $body, $m) ? [$m[1], $m[2] ?? null] : [null, null];
    }

    private function isGlob(array $options): bool
    {
        return strpbrk((string) ($options['file'] ?? ''), '*?[') !== false;
    }

    /** @return list<string> absolute paths, sorted */
    private function files(array $options): array
    {
        if (empty($options['file'])) {
            throw new RuntimeException('checklist widget needs `file:`');
        }
        $pattern = ProjectRegistry::expandPath((string) $options['file'], $options['path'] ?? null);
        if ($this->isGlob($options)) {
            $files = array_values(array_filter(glob($pattern) ?: [], 'is_file'));
            sort($files);

            return $files ?: throw new RuntimeException("No files match {$options['file']}");
        }
        if (! is_file($pattern)) {
            throw new RuntimeException("File not found: {$pattern}");
        }

        return [$pattern];
    }

    /** The file an action names: it has to be one this widget shows. */
    private function pick(array $options, string $rel): string
    {
        $files = $this->files($options);
        if (! $this->isGlob($options)) {
            return $files[0];
        }
        foreach ($files as $file) {
            if ($this->relative($file, $options) === $rel) {
                return $file;
            }
        }

        throw new RuntimeException("{$rel} isn't part of this checklist any more. Reload the page.");
    }

    private function relative(string $file, array $options): string
    {
        $base = rtrim((string) ($options['path'] ?? ''), '/').'/';

        return $base !== '/' && str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /** status and title from YAML-ish front matter ("name:" with an optional "id:"). */
    private function frontMatter(string $text): array
    {
        $meta = ['status' => null, 'title' => null];
        if (! preg_match('/\A---\r?\n(.*?)\r?\n---/s', $text, $m)) {
            return $meta;
        }
        preg_match_all('/^(\w+):\s*(.*?)\s*$/m', $m[1], $pairs, PREG_SET_ORDER);
        $f = collect($pairs)->mapWithKeys(fn ($p) => [$p[1] => trim($p[2], '"\'')]);
        $meta['status'] = $f->get('status') ?: null;
        if ($f->get('name')) {
            $meta['title'] = trim(($f->get('id') ? $f->get('id').': ' : '').$f->get('name'));
        }

        return $meta;
    }

    /** Run the widget's `after:` command in the project folder. Returns a note for the message if it failed. */
    private function runAfter(array $options): string
    {
        $cmd = $options['after'] ?? null;
        if (! $cmd) {
            return '';
        }
        $cmd = array_map('strval', (array) $cmd);
        if ($cmd[0] === 'node' && is_executable((string) config('muster.node'))) {
            $cmd[0] = config('muster.node');
        }
        $result = Process::path($options['path'] ?? base_path())->timeout(60)->run($cmd);
        if ($result->successful()) {
            return '';
        }
        $why = strtok(trim($result->errorOutput() ?: $result->output()), "\n") ?: 'exit '.$result->exitCode();

        return '. The file is saved, but `'.implode(' ', (array) $options['after'])."` failed: {$why}";
    }

    private function format(string $text, array $options): string
    {
        return $options['format'] ?? (preg_match('/^\s*[-*] \[[ xX]\]/m', $text) ? 'checkbox' : 'strikethrough');
    }

    /** Same folder temp file + rename, keeping the file's permissions. */
    private function write(string $file, string $contents): void
    {
        $tmp = dirname($file).'/.'.basename($file).'.muster-'.getmypid();
        if (file_put_contents($tmp, $contents) === false) {
            throw new RuntimeException('Could not write next to '.basename($file));
        }
        @chmod($tmp, fileperms($file) & 0777);
        if (! rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Could not replace '.basename($file));
        }
    }

    private function log(Project $project, string $file, int $line, string $before, string $after): void
    {
        $entry = ['at' => now(config('muster.timezone'))->toIso8601String(), 'project' => $project->slug, 'file' => $file, 'line' => $line, 'before' => $before, 'after' => $after];
        file_put_contents(config('muster.task_log'), json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
    }

    /** Use a leading **bold phrase** as the title; the rest is detail. */
    private function split(string $body): array
    {
        $body = trim($body);
        if (preg_match('/^(?:~~)?\*\*(.+?)\*\*(.*)$/s', $body, $m)) {
            $detail = preg_replace('/^\s*\('.self::DATE.'[^)]*\)\s*/', '', $m[2]);       // checkbox stamp
            $detail = preg_replace('/~~\s*\(done '.self::DATE.'[^)]*\)\s*$/', '', $detail); // strikethrough stamp

            return [Markdown::plain(rtrim($m[1], '.:')), Markdown::plain($detail)];
        }
        $plain = Markdown::plain(preg_replace('/\s*\((?:done )?'.self::DATE.'[^)]*\)\s*$/', '', $body));
        if (preg_match('/^(.{20,140}?[.:])\s+(.+)$/', $plain, $m)) {
            return [rtrim($m[1], '.:'), $m[2]];
        }

        return [$plain, ''];
    }
}
