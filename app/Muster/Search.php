<?php

namespace App\Muster;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * Ctrl+K search: project names, markdown file names, and markdown contents
 * across every registered project's folder, via ripgrep.
 */
class Search
{
    /** Folders never worth searching. */
    private const EXCLUDE = ['node_modules', 'vendor', '.git', 'storage', 'dist', 'build', '.astro', '.cache', '.venv', '__pycache__'];

    public function __construct(private readonly ProjectRegistry $registry) {}

    /**
     * @return array{projects: list<array>, files: list<array>, truncated: bool}
     */
    public function run(string $query, int $limit = 25): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return ['projects' => [], 'files' => [], 'truncated' => false];
        }
        $needle = mb_strtolower($query);

        $projects = $this->registry->visible()->filter->pathExists()->values();
        $projectHits = $this->registry->visible()
            ->filter(fn ($p) => str_contains(mb_strtolower($p->name.' '.$p->description.' '.$p->group), $needle))
            ->map(fn ($p) => ['slug' => $p->slug, 'name' => $p->name, 'group' => $p->group, 'color' => $p->color])
            ->values()->all();

        // Search each folder once: drop project paths that sit inside another project's path.
        $roots = $projects->pluck('path')->unique()->sortBy(fn ($p) => strlen($p))->values();
        $roots = $roots->reject(fn ($p, $i) => $roots->take($i)->contains(fn ($outer) => str_starts_with($p.'/', rtrim($outer, '/').'/')))->values()->all();
        if (! $roots) {
            return ['projects' => $projectHits, 'files' => [], 'truncated' => false];
        }

        $files = [];

        // Content matches.
        $rg = Process::timeout(8)->run(array_merge(
            ['rg', '--json', '--no-ignore', '--ignore-case', '--fixed-strings', '--max-count', '3', '--max-columns', '400', '--max-filesize', '2M', '-g', '*.md'],
            $this->excludeGlobs(), ['--', $query], $roots,
        ));
        foreach (preg_split('/\n/', $rg->output()) as $line) {
            $j = json_decode($line, true);
            if (($j['type'] ?? '') !== 'match') {
                continue;
            }
            $path = $j['data']['path']['text'] ?? null;
            if (! $path) {
                continue;
            }
            $files[$path] ??= ['path' => $path, 'score' => 0, 'snippets' => []];
            $files[$path]['score'] += 1;
            if (count($files[$path]['snippets']) < 2) {
                $files[$path]['snippets'][] = [
                    'line' => $j['data']['line_number'] ?? null,
                    'html' => $this->snippet((string) ($j['data']['lines']['text'] ?? ''), $query),
                ];
            }
        }

        // File-name matches rank above content matches.
        foreach ($this->fileList($roots) as $path) {
            if (str_contains(mb_strtolower(basename($path)), $needle)) {
                $files[$path] ??= ['path' => $path, 'score' => 0, 'snippets' => []];
                $files[$path]['score'] += 10;
            }
        }

        $byDepth = $projects->sortByDesc(fn ($p) => strlen($p->path))->values();
        $results = [];
        foreach ($files as $path => $f) {
            $project = $byDepth->first(fn ($p) => str_starts_with($path, rtrim($p->path, '/').'/'));
            if (! $project) {
                continue;
            }
            $relative = substr($path, strlen(rtrim($project->path, '/')) + 1);
            $results[] = $f + [
                'project' => ['slug' => $project->slug, 'name' => $project->name, 'color' => $project->color],
                'relative' => $relative,
                'title' => $this->title($path) ?? basename($path),
                'mtime' => @filemtime($path) ?: 0,
                'url' => route('doc', ['slug' => $project->slug, 'f' => $relative, 'q' => $query]),
            ];
        }
        usort($results, fn ($a, $b) => [$b['score'], $b['mtime']] <=> [$a['score'], $a['mtime']]);

        return [
            'projects' => $projectHits,
            'files' => array_slice($results, 0, $limit),
            'truncated' => count($results) > $limit,
        ];
    }

    private function excludeGlobs(): array
    {
        return collect(self::EXCLUDE)->flatMap(fn ($d) => ['-g', "!**/{$d}/**"])->all();
    }

    /** Every markdown file under the roots, cached briefly so typing stays fast. */
    private function fileList(array $roots): array
    {
        return Cache::remember('search:files:'.md5(implode('|', $roots)), 120, function () use ($roots) {
            $r = Process::timeout(8)->run(array_merge(['rg', '--files', '--no-ignore', '-g', '*.md'], $this->excludeGlobs(), $roots));

            return array_values(array_filter(explode("\n", $r->output())));
        });
    }

    /** The first "# " heading in the first 4 KB. */
    private function title(string $path): ?string
    {
        $head = @file_get_contents($path, false, null, 0, 4096) ?: '';

        return preg_match('/^#\s+(.+)$/m', $head, $m) ? Markdown::plain($m[1]) : null;
    }

    /** One line around the first match, HTML-escaped, with the match in <mark>. */
    private function snippet(string $line, string $query): string
    {
        $plain = Markdown::plain($line);
        $pos = mb_stripos($plain, $query);
        if ($pos === false) {
            return e(mb_strimwidth($plain, 0, 160, '…'));
        }
        $start = max(0, $pos - 60);
        $text = ($start > 0 ? '…' : '').mb_substr($plain, $start, 160).(mb_strlen($plain) > $start + 160 ? '…' : '');
        $offset = mb_stripos($text, $query);

        return e(mb_substr($text, 0, $offset))
            .'<mark>'.e(mb_substr($text, $offset, mb_strlen($query))).'</mark>'
            .e(mb_substr($text, $offset + mb_strlen($query)));
    }
}
