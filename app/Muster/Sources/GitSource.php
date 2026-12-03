<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use App\Muster\ProjectRegistry;
use Illuminate\Support\Facades\Process;

/**
 * Local git state for one or more repos: branch, last commit, uncommitted files,
 * ahead/behind its upstream (as of the last fetch; this never fetches).
 *
 *   type: git
 *   repos: [".", "../other-repo"]   # defaults to the project path
 */
class GitSource implements Source
{
    public static function type(): string
    {
        return 'git';
    }

    public function title(array $options): string
    {
        return 'Repository';
    }

    public function snapshot(Project $project, array $options): array
    {
        $repos = (array) ($options['repos'] ?? [$options['path'] ?? '.']);

        return ['repos' => array_map(fn ($r) => $this->repo(ProjectRegistry::expandPath($r, $options['path'] ?? null)), $repos)];
    }

    private function repo(string $dir): array
    {
        $git = fn (string ...$args) => Process::path($dir)->timeout(5)->run(['git', ...$args]);

        $top = $git('rev-parse', '--show-toplevel');
        if (! $top->successful()) {
            return ['path' => $dir, 'name' => basename($dir), 'error' => 'Not a git repository'];
        }

        $log = $git('log', '-1', '--format=%h%x09%cI%x09%s');
        [$hash, $date, $subject] = array_pad(explode("\t", trim($log->output()), 3), 3, '');

        $dirty = array_filter(explode("\n", trim($git('status', '--porcelain')->output())));
        $counts = $git('rev-list', '--left-right', '--count', '@{upstream}...HEAD');
        [$behind, $ahead] = $counts->successful() ? array_map('intval', preg_split('/\s+/', trim($counts->output()))) : [null, null];

        $week = (int) trim($git('rev-list', '--count', '--since=7.days', 'HEAD')->output());

        return [
            'path' => $dir,
            'name' => basename(trim($top->output())),
            'branch' => trim($git('branch', '--show-current')->output()) ?: '(detached)',
            'hash' => $hash,
            'date' => $date ?: null,
            'subject' => $subject,
            'dirty' => count($dirty),
            'ahead' => $ahead,
            'behind' => $behind,
            'has_upstream' => $counts->successful(),
            'commits_7d' => $week,
            'remote' => trim($git('remote', 'get-url', 'origin')->output()) ?: null,
        ];
    }
}
