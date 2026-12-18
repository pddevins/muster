<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use App\Muster\ProjectFiles;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Every markdown file under a folder, grouped by top-level subfolder and
 * sorted by name: a table of contents for doc-heavy projects. Each file links
 * to the built-in viewer when it sits inside the project's own path.
 *
 * Agent instruction files (AGENTS.md, CLAUDE.md, anything under .claude/ and
 * similar) are listed but flagged, and the view hides them until "Show all".
 *
 * `media: true` adds every other file the browser may open (images, PDFs,
 * text), listed after the docs in each folder. `labels:` maps a folder name
 * to the heading shown for it.
 */
class DocsSource implements Source
{
    private const SKIP = ['vendor', 'node_modules', '.git', 'storage', 'dist', 'build', '.cache', '__pycache__', '.venv', '.idea', '.astro'];

    private const MAX_FILES = 2000;

    /** File names (lowercase) that hold instructions for AI coding agents. */
    private const AGENT_FILES = ['agents.md', 'agent.md', 'claude.md', 'claude.local.md', 'gemini.md', 'copilot-instructions.md', 'skill.md'];

    /** Folders that exist only for agents. Walked despite the leading dot; everything inside is agent material. */
    private const AGENT_DIRS = ['.claude', '.cursor', '.gemini', '.codex', '.windsurf', '.agents'];

    public static function type(): string
    {
        return 'docs';
    }

    public function title(array $options): string
    {
        return 'Docs';
    }

    public function snapshot(Project $project, array $options): array
    {
        $root = realpath((string) ($options['path'] ?? ''));
        if (! $root || ! is_dir($root)) {
            throw new RuntimeException('Folder not found: '.($options['path'] ?? ''));
        }
        $skip = array_merge(self::SKIP, (array) ($options['exclude'] ?? []));
        $projectRoot = $project->path ? realpath($project->path) : false;
        // Links only work for files the doc viewer will serve: inside the project path.
        $linkBase = $projectRoot && ($root === $projectRoot || str_starts_with($root, $projectRoot.'/'))
            ? ltrim(substr($root, strlen($projectRoot)), '/')
            : null;

        $dirIt = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator($dirIt, fn ($f) => ! in_array($f->getFilename(), $skip, true)
            && (! str_starts_with($f->getFilename(), '.') || ($f->isDir() && in_array($f->getFilename(), self::AGENT_DIRS, true))));
        $it = new RecursiveIteratorIterator($filter);
        $it->setMaxDepth((int) ($options['depth'] ?? 4));
        $media = (bool) ($options['media'] ?? false);

        $groups = [];
        $count = 0;
        foreach ($it as $f) {
            $ext = strtolower($f->getExtension());
            if (! $f->isFile() || ($ext !== 'md' && ! ($media && ProjectFiles::kind($f->getFilename()) !== null))) {
                continue;
            }
            if (++$count > self::MAX_FILES) {
                break;
            }
            $rel = substr($f->getPathname(), strlen($root) + 1);
            $folder = str_contains($rel, '/') ? strstr($rel, '/', true) : '';
            $groups[$folder][] = [
                'path' => $folder === '' ? $rel : substr($rel, strlen($folder) + 1),
                'title' => $ext === 'md' ? $this->heading($f->getPathname()) : null,
                'kind' => $ext === 'md' ? 'markdown' : ProjectFiles::kind($f->getFilename()),
                'ext' => $ext,
                'link' => $linkBase === null ? null : ltrim($linkBase.'/'.$rel, '/'),
                'mtime' => $f->getMTime(),
                'agent' => $this->isAgent($rel),
            ];
        }

        // A folder holding nothing but agent files is an agent folder: hidden whole, listed last.
        $agentOnly = array_map(fn ($files) => ! in_array(false, array_column($files, 'agent'), true), $groups);
        // Top-level files first, then folders by name (numbered folders keep their order).
        uksort($groups, fn ($a, $b) => [$a !== '', $a !== '' && $agentOnly[$a], strnatcasecmp($a, $b)]
            <=> [$b !== '', $b !== '' && $agentOnly[$b], 0]);
        $out = [];
        $newest = null;
        $visible = 0;
        foreach ($groups as $folder => $files) {
            // Docs before media, then files in the folder itself before its subfolders, then by name.
            usort($files, fn ($a, $b) => [$a['ext'] !== 'md', substr_count($a['path'], '/'), strnatcasecmp($a['path'], $b['path'])]
                <=> [$b['ext'] !== 'md', substr_count($b['path'], '/'), 0]);
            foreach ($files as $file) {
                if ($file['agent']) {
                    continue;
                }
                $visible++;
                if (! $newest || $file['mtime'] > $newest['mtime']) {
                    $newest = $file + ['folder' => $folder];
                }
            }
            $out[] = ['folder' => (string) $folder, 'files' => $files, 'agent' => $agentOnly[$folder]];
        }
        $listed = min($count, self::MAX_FILES);

        $labels = array_map('strval', (array) ($options['labels'] ?? []));

        return ['groups' => $out, 'labels' => $labels, 'media' => $media, 'count' => $visible, 'hidden' => $listed - $visible, 'truncated' => $count > self::MAX_FILES, 'newest' => $newest];
    }

    /** Whether a path (relative to the widget folder) is agent instruction material. */
    private function isAgent(string $rel): bool
    {
        $parts = explode('/', $rel);
        if (in_array(strtolower(end($parts)), self::AGENT_FILES, true)) {
            return true;
        }

        return (bool) array_intersect(array_slice($parts, 0, -1), self::AGENT_DIRS);
    }

    /** The file's first level-1 heading, read from its first 4 KB, or null. */
    private function heading(string $file): ?string
    {
        $head = @file_get_contents($file, false, null, 0, 4096);
        if ($head === false) {
            return null;
        }
        if (preg_match('/^#[ \t]+(.+?)[ \t#]*$/mu', $head, $m)) {
            return mb_strimwidth(trim($m[1]), 0, 120, '…');
        }

        return null;
    }
}
