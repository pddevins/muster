<?php

namespace App\Muster;

/**
 * Small, forgiving readers for the markdown files projects keep their state in.
 */
class Markdown
{
    /**
     * Strip inline markdown to plain text: links, bold, italics, code, strikethrough.
     */
    public static function plain(string $text): string
    {
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = preg_replace('/(\*\*|__|~~|`)/', '', $text);
        $text = preg_replace('/(?<![\w*])\*(?!\s)([^*]+)(?<!\s)\*(?!\w)/', '$1', $text);
        $text = str_replace('\\|', '|', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /** The first link target in a cell, if any. */
    public static function linkTarget(string $text): ?string
    {
        return preg_match('/\[[^\]]*\]\(([^)]+)\)/', $text, $m) ? $m[1] : null;
    }

    /** Split one table row on unescaped pipes. @return list<string> */
    public static function cells(string $line): array
    {
        $line = trim($line);
        $line = preg_replace('/^\||\|$/', '', $line);
        $parts = preg_split('/(?<!\\\\)\|/', $line);

        return array_map('trim', $parts);
    }

    /**
     * Every table in a document, each with the nearest heading above it.
     * Rows are keyed by header text; raw (unstripped) cells are kept.
     *
     * @return list<array{heading: string, headers: list<string>, rows: list<array<string, string>>}>
     */
    public static function tables(string $markdown): array
    {
        $lines = preg_split('/\r?\n/', $markdown);
        $tables = [];
        $heading = '';
        $n = count($lines);

        for ($i = 0; $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match('/^#{1,6}\s+(.*)$/', $line, $m)) {
                $heading = trim($m[1]);

                continue;
            }
            $isRow = str_starts_with(ltrim($line), '|');
            $nextIsRule = $i + 1 < $n && preg_match('/^\s*\|?\s*:?-{3,}/', $lines[$i + 1]);
            if (! $isRow || ! $nextIsRule) {
                continue;
            }

            $headers = array_map([self::class, 'plain'], self::cells($line));
            $rows = [];
            for ($j = $i + 2; $j < $n && str_starts_with(ltrim($lines[$j]), '|'); $j++) {
                $cells = self::cells($lines[$j]);
                $row = [];
                foreach ($headers as $k => $h) {
                    $row[$h] = $cells[$k] ?? '';
                }
                $rows[] = $row;
            }
            $tables[] = ['heading' => $heading, 'headers' => $headers, 'rows' => $rows];
            $i = $j - 1;
        }

        return $tables;
    }

    /** First table whose heading matches the regex. */
    public static function tableUnder(string $markdown, string $headingRegex): ?array
    {
        foreach (self::tables($markdown) as $t) {
            if (preg_match($headingRegex, $t['heading'])) {
                return $t;
            }
        }

        return null;
    }
}
