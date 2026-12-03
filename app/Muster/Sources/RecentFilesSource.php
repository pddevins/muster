<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * The most recently changed files under a folder: a cheap activity feed for
 * projects that aren't git repos.
 */
class RecentFilesSource implements Source
{
    private const SKIP = ['vendor', 'node_modules', '.git', 'storage', 'dist', 'build', '.cache', '__pycache__', '.venv', '.idea', '.astro'];

    public static function type(): string
    {
        return 'recent-files';
    }

    public function title(array $options): string
    {
        return 'Recently changed';
    }

    public function snapshot(Project $project, array $options): array
    {
        $root = $options['path'] ?? null;
        if (! $root || ! is_dir($root)) {
            throw new RuntimeException("Folder not found: {$root}");
        }
        $skip = array_merge(self::SKIP, (array) ($options['exclude'] ?? []));
        $maxDepth = (int) ($options['depth'] ?? 4);

        $dirIt = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator($dirIt, fn ($f) => ! in_array($f->getFilename(), $skip, true) && ! str_starts_with($f->getFilename(), '.'));
        $it = new RecursiveIteratorIterator($filter);
        $it->setMaxDepth($maxDepth);

        $files = [];
        $seen = 0;
        foreach ($it as $f) {
            if (++$seen > 20000) {
                break;
            }
            if ($f->isFile()) {
                $files[] = ['path' => substr($f->getPathname(), strlen($root) + 1), 'mtime' => $f->getMTime()];
            }
        }
        usort($files, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);

        return ['files' => array_slice($files, 0, (int) ($options['limit'] ?? 6)), 'root' => $root];
    }
}
