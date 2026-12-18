<?php

namespace App\Muster;

use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Archive and unarchive: sets the top-level `status:` line of a registry file.
 *
 * One line changes, in place, keeping any trailing comment; the rest of the file
 * (comments, order, quoting) is left byte for byte. The result is parsed back and
 * refused unless only `status` changed. Atomic, and logged to the task log.
 */
class ProjectStatus
{
    public function __construct(private readonly ProjectRegistry $registry) {}

    public function archive(Project $project): string
    {
        $this->set($project, 'archived');

        return "{$project->name} archived. It's off the overview, the sidebar, search, alerts and the digest until you unarchive it.";
    }

    public function unarchive(Project $project): string
    {
        $this->set($project, 'active');

        return "{$project->name} is active again.";
    }

    public function set(Project $project, string $status): void
    {
        if (! in_array($status, ProjectRegistry::STATUSES, true)) {
            throw new RuntimeException("Unknown status {$status}.");
        }
        $file = $project->file;
        if ($file === '' || ! is_file($file)) {
            throw new RuntimeException("{$project->name} has no registry file to change.");
        }

        $raw = (string) file_get_contents($file);
        $before = $this->parse($raw, $file);
        if (($before['status'] ?? 'active') === $status) {
            return;
        }

        $eol = str_contains($raw, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $raw);

        // Top-level keys only: an indented `status:` belongs to a widget.
        $hits = array_keys(array_filter($lines, fn ($l) => preg_match('/^status\s*:/', $l)));
        if (count($hits) > 1) {
            throw new RuntimeException(basename($file).' has more than one `status:` line. Fix it by hand.');
        }

        if ($hits) {
            $i = $hits[0];
            $old = $lines[$i];
            preg_match('/^status\s*:\s*[^#]*?(\s+#.*)?$/', $old, $m);
            $lines[$i] = "status: {$status}".($m[1] ?? '');
            $line = $i + 1;
        } else {
            $old = '';
            $name = array_keys(array_filter($lines, fn ($l) => preg_match('/^name\s*:/', $l)));
            $at = $name ? $name[0] + 1 : (($lines[0] ?? '') === '---' ? 1 : 0);
            array_splice($lines, $at, 0, ["status: {$status}"]);
            $line = $at + 1;
        }

        $contents = implode($eol, $lines);
        $after = $this->parse($contents, $file);
        $written = $after['status'] ?? null;
        unset($before['status'], $after['status']);
        if ($written !== $status || $after !== $before) {
            throw new RuntimeException('Changing the status line in '.basename($file).' would change more than the status. Edit it by hand.');
        }

        $this->write($file, $contents);
        $this->log($project, $file, $line, $old, "status: {$status}");
        $this->registry->forget();
    }

    private function parse(string $yaml, string $file): array
    {
        try {
            $data = Yaml::parse($yaml);
        } catch (ParseException $e) {
            throw new RuntimeException(basename($file).' does not parse, so it was left alone: '.$e->getMessage());
        }
        if (! is_array($data)) {
            throw new RuntimeException(basename($file).' is not a YAML mapping, so it was left alone.');
        }

        return $data;
    }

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
        @mkdir(dirname(config('muster.task_log')), 0700, true);
        file_put_contents(config('muster.task_log'), json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
    }
}
