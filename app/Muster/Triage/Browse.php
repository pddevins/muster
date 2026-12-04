<?php

namespace App\Muster\Triage;

/**
 * Search, filter, sort and page the triage rows for one viewer. The UI state
 * ($ui) lives on the Livewire widget, so a poll keeps it.
 */
class Browse
{
    /** Flag => [label, icon, text color]. Order is the "flag" sort order, most important first. */
    public const FLAGS = [
        'important' => ['Important', '★', 'text-warning'],
        'possibility' => ['Possibility', '?', 'text-s1'],
        'unlikely' => ['Unlikely', '↓', 'text-ink-2'],
        'discard' => ['Discard', '✕', 'text-critical-text'],
    ];

    public const FLAG_COLUMN = '_flag';

    public const PAGE = 100;

    /**
     * @param  list<array{key: string, cells: array<string, string>, flag: ?string}>  $rows
     * @param  array{q?: string, show?: string, sort?: string, dir?: string, limit?: int}  $ui
     * @param  array<string, string>  $types  column => number|date|text
     * @return array{rows: list<array>, matched: int, counts: array<string, int>, ui: array}
     */
    public static function apply(array $rows, array $ui, array $types): array
    {
        $ui = self::normalize($ui, $types);

        $counts = ['all' => 0, 'untriaged' => 0] + array_fill_keys(array_keys(self::FLAGS), 0);
        foreach ($rows as $r) {
            $counts[$r['flag'] ?? 'untriaged']++;
            if ($r['flag'] !== 'discard') {
                $counts['all']++;
            }
        }

        $words = preg_split('/\s+/', mb_strtolower(trim($ui['q'])), -1, PREG_SPLIT_NO_EMPTY);
        $rows = array_values(array_filter($rows, function ($r) use ($ui, $words) {
            $show = match ($ui['show']) {
                'all' => $r['flag'] !== 'discard',
                'untriaged' => $r['flag'] === null,
                default => $r['flag'] === $ui['show'],
            };
            if (! $show) {
                return false;
            }
            $hay = mb_strtolower(implode(' ', $r['cells']));
            foreach ($words as $w) {
                if (! str_contains($hay, $w)) {
                    return false;
                }
            }

            return true;
        }));

        if ($ui['sort'] !== '') {
            $col = $ui['sort'];
            $type = $col === self::FLAG_COLUMN ? 'flag' : ($types[$col] ?? 'text');
            $rank = array_flip(array_keys(self::FLAGS));
            $sortKey = fn ($r) => match ($type) {
                'flag' => $r['flag'] === null ? count($rank) - 1.5 : $rank[$r['flag']],   // untriaged sits between unlikely and discard
                'number' => Table::number($r['cells'][$col] ?? ''),
                'date' => Table::date($r['cells'][$col] ?? ''),
                default => ($r['cells'][$col] ?? '') === '' ? null : $r['cells'][$col],
            };
            $dir = $ui['dir'] === 'desc' ? -1 : 1;
            // Stable, and blanks always last whichever way it's sorted.
            $keyed = array_map(fn ($r, $i) => [$sortKey($r), $i, $r], $rows, array_keys($rows));
            usort($keyed, function ($a, $b) use ($dir, $type) {
                if ($a[0] === null || $b[0] === null) {
                    return [$a[0] === null, $a[1]] <=> [$b[0] === null, $b[1]];
                }
                $c = $type === 'text' ? strnatcasecmp($a[0], $b[0]) : $a[0] <=> $b[0];

                return $c !== 0 ? $c * $dir : $a[1] <=> $b[1];
            });
            $rows = array_column($keyed, 2);
        }

        return ['rows' => array_slice($rows, 0, $ui['limit']), 'matched' => count($rows), 'counts' => $counts, 'ui' => $ui];
    }

    /** Fill defaults and drop anything the browser sent that isn't a known value. */
    public static function normalize(array $ui, array $types): array
    {
        $show = (string) ($ui['show'] ?? 'all');
        $sort = (string) ($ui['sort'] ?? '');

        return [
            'q' => mb_substr((string) ($ui['q'] ?? ''), 0, 200),
            'show' => in_array($show, ['all', 'untriaged', ...array_keys(self::FLAGS)], true) ? $show : 'all',
            'sort' => $sort === self::FLAG_COLUMN || array_key_exists($sort, $types) ? $sort : '',
            'dir' => ($ui['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'limit' => max(self::PAGE, min(100000, (int) ($ui['limit'] ?? self::PAGE))),
        ];
    }

    /** The UI state after clicking a column header: asc, then desc, then back to file order. */
    public static function nextSort(array $ui, string $col): array
    {
        if (($ui['sort'] ?? '') !== $col) {
            return ['sort' => $col, 'dir' => 'asc'];
        }

        return ($ui['dir'] ?? 'asc') === 'asc' ? ['sort' => $col, 'dir' => 'desc'] : ['sort' => '', 'dir' => 'asc'];
    }
}
