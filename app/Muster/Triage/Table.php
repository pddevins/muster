<?php

namespace App\Muster\Triage;

use RuntimeException;

/**
 * A CSV or TSV file read into rows keyed by column name, plus guesses about
 * each column (what it holds, how to sort it, where to show it) that YAML can
 * override. Shared by the triage widget and `muster:import-table`.
 */
class Table
{
    /** Columns shown in the table when YAML names none. */
    public const MAX_COLUMNS = 6;

    /**
     * @param  list<string>  $header
     * @param  list<array<string, string>>  $rows
     */
    public function __construct(public readonly array $header, public readonly array $rows) {}

    public static function read(string $file): self
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('File not found: '.$file);
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (! in_array($ext, ['csv', 'tsv', 'txt'], true)) {
            throw new RuntimeException("Can't read .{$ext} here. Convert it with `php artisan muster:import-table` first.");
        }

        $h = fopen($file, 'r');
        $first = (string) fgets($h);
        rewind($h);
        $delim = $ext === 'tsv' || substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',';

        $header = null;
        $rows = [];
        while (($cells = fgetcsv($h, null, $delim, '"', '')) !== false) {
            if ($cells === [null]) {
                continue;   // blank line
            }
            if ($header === null) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                $header = self::names($cells);

                continue;
            }
            $cells = array_pad(array_slice($cells, 0, count($header)), count($header), '');
            $rows[] = array_combine($header, array_map(fn ($c) => trim((string) $c), $cells));
        }
        fclose($h);

        if ($header === null) {
            throw new RuntimeException(basename($file).' is empty.');
        }

        return new self($header, $rows);
    }

    /**
     * Column roles: YAML wins, guesses fill the rest.
     *
     * @return array{key: ?string, columns: list<string>, detail: list<string>, badge: list<string>, other: list<string>, types: array<string, string>}
     */
    public function layout(array $options = []): array
    {
        $stats = $this->stats();
        $key = $options['key'] ?? $this->guessKey($stats);
        if ($key !== null && ! in_array($key, $this->header, true)) {
            throw new RuntimeException("Key column `{$key}` isn't in the file. Columns: ".implode(', ', $this->header).'.');
        }

        $short = array_values(array_filter($this->header, fn ($c) => $stats[$c]['short'] && $stats[$c]['distinct'] > 1));
        $guessColumns = array_slice(array_values(array_unique(array_filter([$key, ...$short]))), 0, self::MAX_COLUMNS);
        $columns = $this->known($options['columns'] ?? $guessColumns, 'columns');
        $detail = $this->known($options['detail'] ?? array_values(array_filter($this->header, fn ($c) => ! $stats[$c]['short'] && $stats[$c]['distinct'] > 1)), 'detail');
        $badge = $this->known($options['badge'] ?? array_values(array_filter($columns, fn ($c) => $c !== $key && $stats[$c]['badge'])), 'badge');

        return [
            'key' => $key,
            'columns' => $columns,
            'detail' => array_values(array_diff($detail, $columns)),
            'badge' => $badge,
            'other' => array_values(array_diff($this->header, $columns, $detail)),
            'types' => array_map(fn ($s) => $s['type'], $stats),
        ];
    }

    /**
     * Each row's id: the key column's value, or a hash of the row when no column is unique.
     *
     * @return list<string>
     */
    public function keys(?string $key): array
    {
        if ($key === null) {
            return array_map(fn ($r) => '#'.substr(sha1(json_encode(array_values($r))), 0, 12), $this->rows);
        }
        $keys = array_column($this->rows, $key);
        $dupes = array_keys(array_filter(array_count_values($keys), fn ($n) => $n > 1));
        if ($dupes || in_array('', $keys, true)) {
            throw new RuntimeException("Key column `{$key}` must be filled in and unique on every row".($dupes ? '; repeated: '.implode(', ', array_slice($dupes, 0, 5)) : '').'.');
        }

        return array_map('strval', $keys);
    }

    /** @return array<string, array{distinct: int, short: bool, unique: bool, type: string, badge: bool}> */
    private function stats(): array
    {
        $out = [];
        foreach ($this->header as $col) {
            $vals = array_column($this->rows, $col);
            $filled = array_values(array_filter($vals, fn ($v) => $v !== ''));
            $lens = array_map('mb_strlen', $filled) ?: [0];
            $out[$col] = [
                'distinct' => count(array_unique($filled)),
                'short' => array_sum($lens) / count($lens) <= 32 && max($lens) <= 70,
                'unique' => $filled && count($filled) === count($vals) && count(array_unique($filled)) === count($filled),
                'type' => $type = self::guessType($filled),
            ];
            // A badge: short text from a small set of values that repeat (a tier, a stage, a status).
            $d = $out[$col]['distinct'];
            $out[$col]['badge'] = $type === 'text' && $out[$col]['short'] && $d > 1 && $d <= 8 && $d < count($filled)
                && (count($this->rows) < 10 || $d <= count($this->rows) / 2);
        }

        return $out;
    }

    private function guessKey(array $stats): ?string
    {
        foreach ($this->header as $col) {
            if ($stats[$col]['unique'] && $stats[$col]['short']) {
                return $col;
            }
        }

        return null;
    }

    /** "number", "date" or "text": decides how the column sorts. */
    public static function guessType(array $values): string
    {
        if (! $values) {
            return 'text';
        }
        $n = count($values);
        $numbers = count(array_filter($values, fn ($v) => self::number($v) !== null));
        if ($numbers / $n >= 0.9) {
            return 'number';
        }
        $dates = count(array_filter($values, fn ($v) => self::date($v) !== null));

        return $dates / $n >= 0.8 ? 'date' : 'text';
    }

    public static function number(string $v): ?float
    {
        if (! preg_match('/^\s*[-+]?[$€£]?\s*(\d[\d,]*(?:\.\d+)?|\.\d+)\s*([%kKmMbB])?\s*$/', $v, $m)) {
            return null;
        }
        $num = (float) str_replace(',', '', $m[1]);

        return $num * match (strtolower($m[2] ?? '')) { 'k' => 1e3, 'm' => 1e6, 'b' => 1e9, default => 1 } * (str_contains($v, '-') ? -1 : 1);
    }

    /** A timestamp for short date-like text ("2026-12-09", "Wed Dec 9 (on the drive)"), or null. */
    public static function date(string $v): ?int
    {
        $v = trim(preg_replace('/\([^)]*\)/', '', $v));
        if ($v === '' || mb_strlen($v) > 40 || ! preg_match('/\d/', $v) || ! preg_match('/[a-z]{3}|\d[-\/.]\d/i', $v)) {
            return null;
        }
        $t = strtotime($v);

        return $t === false ? null : $t;
    }

    /** @return list<string> */
    private function known(array $cols, string $what): array
    {
        $missing = array_diff($cols, $this->header);
        if ($missing) {
            throw new RuntimeException("`{$what}` names columns that aren't in the file: ".implode(', ', $missing).'. Columns: '.implode(', ', $this->header).'.');
        }

        return array_values($cols);
    }

    /** Header names made unique and non-empty, so rows can key on them. */
    private static function names(array $cells): array
    {
        $out = [];
        foreach ($cells as $i => $c) {
            $name = trim((string) $c) ?: 'Column '.($i + 1);
            $base = $name;
            for ($n = 2; in_array($name, $out, true); $n++) {
                $name = "{$base} {$n}";
            }
            $out[] = $name;
        }

        return $out;
    }
}
