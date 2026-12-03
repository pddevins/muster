<?php

namespace App\Muster\Sources;

use App\Muster\Markdown;
use App\Muster\Project;
use App\Muster\ProjectRegistry;
use RuntimeException;

/**
 * Phases with "done/total" task counts from a markdown table, plus optional
 * extra tables shown as short lists (e.g. decisions waiting on you).
 *
 *   type: phases
 *   file: TRACKER.md
 *   heading: Phases           # regex on the heading above the table
 *   columns: { id: "", name: Phase, status: Status, progress: Tasks }
 *   lists:
 *     - { heading: Decisions waiting, title: Decisions waiting on you, columns: ["", Decision, Recommendation] }
 */
class PhaseTableSource implements Source
{
    public static function type(): string
    {
        return 'phases';
    }

    public function title(array $options): string
    {
        return 'Phases';
    }

    public function snapshot(Project $project, array $options): array
    {
        $file = ProjectRegistry::expandPath((string) ($options['file'] ?? 'TRACKER.md'), $options['path'] ?? null);
        if (! is_file($file)) {
            throw new RuntimeException("File not found: {$file}");
        }
        $md = file_get_contents($file);
        $cols = ($options['columns'] ?? []) + ['id' => '', 'name' => 'Phase', 'status' => 'Status', 'progress' => 'Tasks'];

        $table = Markdown::tableUnder($md, '/'.str_replace('/', '\/', $options['heading'] ?? '^Phases$').'/i');
        if (! $table) {
            throw new RuntimeException('No phase table found in '.basename($file));
        }

        $phases = [];
        foreach ($table['rows'] as $r) {
            preg_match('/(\d+)\s*\/\s*(\d+)/', $r[$cols['progress']] ?? '', $m);
            $done = (int) ($m[1] ?? 0);
            $total = (int) ($m[2] ?? 0);
            $phases[] = [
                'id' => Markdown::plain($r[$cols['id']] ?? ''),
                'name' => Markdown::plain($r[$cols['name']] ?? ''),
                'status' => strtolower(Markdown::plain($r[$cols['status']] ?? '')),
                'done' => $done,
                'total' => $total,
                'percent' => $total ? (int) round($done / $total * 100) : 0,
            ];
        }

        $lists = [];
        foreach ((array) ($options['lists'] ?? []) as $spec) {
            $t = Markdown::tableUnder($md, '/'.str_replace('/', '\/', $spec['heading']).'/i');
            $columns = $spec['columns'] ?? ($t['headers'] ?? []);
            $lists[] = [
                'title' => $spec['title'] ?? $spec['heading'],
                'columns' => $columns,
                'rows' => collect($t['rows'] ?? [])->map(fn ($r) => array_map(fn ($c) => Markdown::plain($r[$c] ?? ''), $columns))->all(),
            ];
        }

        $totalTasks = array_sum(array_column($phases, 'total'));
        $doneTasks = array_sum(array_column($phases, 'done'));

        return [
            'phases' => $phases,
            'active' => collect($phases)->firstWhere('status', 'active'),
            'done' => $doneTasks,
            'total' => $totalTasks,
            'percent' => $totalTasks ? (int) round($doneTasks / $totalTasks * 100) : 0,
            'lists' => $lists,
        ];
    }
}
