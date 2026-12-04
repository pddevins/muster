<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use App\Muster\Triage\Browse;
use App\Muster\Triage\Table;
use RuntimeException;

/**
 * Triage a CSV or TSV of anything (leads, bugs, candidates, events) row by row:
 * flag each one important, possibility, unlikely or discard.
 *
 * The table file is never written. Flags live beside it in `<file>.triage.json`
 * (or `state:`), keyed by the key column, so a re-exported list keeps them.
 * Writes are atomic and logged to storage/app/private/task-log.jsonl.
 */
class TriageSource implements Actionable, Source
{
    public static function type(): string
    {
        return 'triage';
    }

    public function title(array $options): string
    {
        return isset($options['file']) ? pathinfo((string) $options['file'], PATHINFO_FILENAME) : 'Triage';
    }

    public function snapshot(Project $project, array $options): array
    {
        $file = $this->file($options);
        $table = Table::read($file);
        $layout = $table->layout($options);
        $keys = $table->keys($layout['key']);
        $state = $this->state($options);

        $rows = [];
        foreach ($table->rows as $i => $cells) {
            $flag = $state['flags'][$keys[$i]]['flag'] ?? null;
            $rows[] = ['key' => $keys[$i], 'cells' => $cells, 'flag' => is_string($flag) && isset(Browse::FLAGS[$flag]) ? $flag : null];
        }

        return [
            'rows' => $rows,
            'layout' => $layout,
            'total' => count($rows),
            'orphans' => count(array_diff_key($state['flags'], array_flip($keys))),
            'editable' => (bool) ($options['editable'] ?? true),
            'file' => $this->relative($project, $file),
        ];
    }

    public function act(Project $project, array $options, string $action, array $payload): string
    {
        if ($action !== 'flag') {
            throw new RuntimeException("Unknown action {$action}");
        }
        if (! ($options['editable'] ?? true)) {
            throw new RuntimeException('This list is read-only (editable: false).');
        }
        $flag = (string) ($payload['flag'] ?? '');
        if ($flag !== '' && ! isset(Browse::FLAGS[$flag])) {
            throw new RuntimeException("Unknown flag {$flag}");
        }

        // Re-read the file: only a key that's in it now can be flagged.
        $file = $this->file($options);
        $table = Table::read($file);
        $key = (string) ($payload['key'] ?? '');
        if (! in_array($key, $table->keys($table->layout($options)['key']), true)) {
            throw new RuntimeException(basename($file).' changed and that row is gone. It has been reloaded.');
        }

        $state = $this->state($options);
        $before = $state['flags'][$key]['flag'] ?? null;
        if ($flag === '') {
            unset($state['flags'][$key]);
        } else {
            $state['flags'][$key] = ['flag' => $flag, 'at' => now(config('muster.timezone'))->toIso8601String()];
        }
        $state['file'] = basename($file);
        ksort($state['flags'], SORT_NATURAL | SORT_FLAG_CASE);
        $state['flags'] = $state['flags'] ?: new \stdClass;   // {} rather than [] when empty
        $this->write($this->statePath($options), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->log($project, $this->statePath($options), $key, $before, $flag ?: null);

        return '';   // the row's own buttons show the change; no banner per click
    }

    private function file(array $options): string
    {
        if (empty($options['file'])) {
            throw new RuntimeException('Set `file:` to a .csv or .tsv in the project.');
        }
        $file = $options['file'];
        $path = str_starts_with($file, '/') ? $file : rtrim((string) $options['path'], '/').'/'.$file;

        return realpath($path) ?: throw new RuntimeException('File not found: '.$file);
    }

    private function statePath(array $options): string
    {
        if (! empty($options['state'])) {
            $s = (string) $options['state'];

            return str_starts_with($s, '/') ? $s : rtrim((string) $options['path'], '/').'/'.$s;
        }

        return $this->file($options).'.triage.json';
    }

    /** @return array{file?: string, flags: array<string, array{flag: string, at: string}>} */
    private function state(array $options): array
    {
        $path = $this->statePath($options);
        if (! is_file($path)) {
            return ['flags' => []];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! is_array($data['flags'] ?? null)) {
            throw new RuntimeException(basename($path).' is not valid triage JSON. Fix or delete it.');
        }

        return $data;
    }

    private function relative(Project $project, string $file): string
    {
        $root = $project->path ? realpath($project->path) : false;

        return $root && str_starts_with($file, $root.'/') ? substr($file, strlen($root) + 1) : $file;
    }

    /** Same folder temp file + rename. */
    private function write(string $file, string $contents): void
    {
        $tmp = dirname($file).'/.'.basename($file).'.muster-'.getmypid();
        if (file_put_contents($tmp, $contents) === false) {
            throw new RuntimeException('Could not write next to '.basename($file));
        }
        if (is_file($file)) {
            @chmod($tmp, fileperms($file) & 0777);
        }
        if (! rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Could not replace '.basename($file));
        }
    }

    private function log(Project $project, string $file, string $key, ?string $before, ?string $after): void
    {
        $entry = ['at' => now(config('muster.timezone'))->toIso8601String(), 'project' => $project->slug, 'file' => $file, 'key' => $key, 'before' => $before, 'after' => $after];
        file_put_contents(config('muster.task_log'), json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
    }
}
