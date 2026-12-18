<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use App\Muster\ProjectFiles;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Every file in a folder, any type, sorted by name: the working documents of
 * a project. Markdown opens in the doc viewer; images, PDFs and text open in
 * the browser. `exclude:` drops names or relative paths (the files a pinned
 * widget already shows, say).
 */
class FilesSource implements Source
{
    private const SKIP = ['vendor', 'node_modules', '.git', 'storage', 'dist', 'build', '.cache', '__pycache__', '.venv', '.idea', '.astro'];

    /** Agent instruction files: not the user's documents. */
    private const AGENT_FILES = ['agents.md', 'agent.md', 'claude.md', 'claude.local.md', 'gemini.md', 'skill.md'];

    private const MAX_FILES = 1000;

    public static function type(): string
    {
        return 'files';
    }

    public function title(array $options): string
    {
        return 'Files';
    }

    public function snapshot(Project $project, array $options): array
    {
        $root = realpath((string) ($options['path'] ?? ''));
        if (! $root || ! is_dir($root)) {
            throw new RuntimeException('Folder not found: '.($options['path'] ?? ''));
        }
        $exclude = array_map('strval', (array) ($options['exclude'] ?? []));

        $dirIt = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator($dirIt, fn ($f) => ! str_starts_with($f->getFilename(), '.')
            && ! in_array($f->getFilename(), self::SKIP, true));
        $it = new RecursiveIteratorIterator($filter);
        $it->setMaxDepth((int) ($options['depth'] ?? 3));

        $files = [];
        foreach ($it as $f) {
            if (! $f->isFile()) {
                continue;
            }
            $rel = substr($f->getPathname(), strlen($root) + 1);
            $name = $f->getFilename();
            if (in_array($rel, $exclude, true) || in_array($name, $exclude, true)
                || in_array(strtolower($name), self::AGENT_FILES, true) || str_ends_with($name, '.triage.json')) {
                continue;
            }
            if (count($files) >= self::MAX_FILES) {
                break;
            }
            $kind = ProjectFiles::kind($name);
            $files[] = [
                'path' => $rel,
                'kind' => $kind,
                'ext' => strtolower($f->getExtension()),
                'size' => $f->getSize(),
                'mtime' => $f->getMTime(),
                // Relative to the project folder, for the doc viewer and file route.
                'link' => $kind ? ProjectFiles::relative($project, $f->getPathname()) : null,
            ];
        }
        usort($files, fn ($a, $b) => strnatcasecmp($a['path'], $b['path']));
        $newest = $files ? collect($files)->sortByDesc('mtime')->first() : null;

        return ['files' => $files, 'newest' => $newest, 'root' => $root];
    }
}
