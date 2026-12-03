<?php

namespace App\Plugins\CareerOps;

use App\Muster\Project;
use App\Muster\ProjectRegistry;
use App\Plugins\Plugins;

/**
 * Ties calendar events and emails to career-ops tracker rows by company name.
 * The career-ops checkout is whichever registry project has a career-ops widget.
 */
class CareerLinks
{
    /** Tracker states where an interview on the calendar is expected. */
    public const INTERVIEW_OK = ['Interview', 'Responded', 'Offer'];

    private ?array $apps = null;

    public function __construct(private readonly ProjectRegistry $registry) {}

    public function root(): ?string
    {
        if (! Plugins::on('career-ops')) {
            return null;
        }
        foreach ($this->registry->all() as $p) {
            foreach ($p->widgets as $w) {
                if ($w['type'] === 'career-ops') {
                    $root = isset($w['path']) ? ProjectRegistry::expandPath($w['path'], $p->path) : $p->path;

                    return $root && is_file("$root/data/applications.md") ? $root : null;
                }
            }
        }

        return null;
    }

    public function project(): ?Project
    {
        return $this->registry->all()->first(fn ($p) => collect($p->widgets)->contains('type', 'career-ops'));
    }

    public function applications(): array
    {
        if ($this->apps === null) {
            $root = $this->root();
            $this->apps = $root ? CareerOpsSource::applications($root) : [];
        }

        return $this->apps;
    }

    /**
     * Tracker rows whose company appears in $text. Rows that are still open
     * (Applied, Interview, ...) come first, then newest first.
     *
     * @return list<array>
     */
    public function matches(string $text, ?array $apps = null): array
    {
        $hay = ' '.self::norm($text).' ';
        $hits = [];
        foreach ($apps ?? $this->applications() as $a) {
            $name = self::companyKey($a['company']);
            if (strlen($name) >= 3 && str_contains($hay, " {$name} ")) {
                $hits[] = $a;
            }
        }
        $rank = fn ($a) => in_array($a['status'], ['Applied', 'Responded', 'Interview', 'Offer'], true) ? 0 : 1;
        usort($hits, fn ($x, $y) => [$rank($x), -$x['id']] <=> [$rank($y), -$y['id']]);

        return $hits;
    }

    public function match(string $text): ?array
    {
        return $this->matches($text)[0] ?? null;
    }

    /** "CodeAI (Code.org)" -> "codeai"; "Acme, Inc." -> "acme". */
    public static function companyKey(string $company): string
    {
        return self::norm(preg_replace('/\s*\(.*\)\s*$/', '', $company));
    }

    public static function norm(string $s): string
    {
        $s = strtolower(html_entity_decode($s, ENT_QUOTES));
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        $s = preg_replace('/\b(inc|llc|ltd|corp|corporation|company|co|the)\b/', ' ', $s);

        return trim(preg_replace('/\s+/', ' ', $s));
    }
}
