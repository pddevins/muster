<?php

namespace App\Console\Commands;

use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('muster:check {slug? : Check one project only}')]
#[Description('Validate the project registry and run every widget once')]
class MusterCheck extends Command
{
    public function handle(ProjectRegistry $registry, SourceFactory $sources): int
    {
        $projects = $this->argument('slug')
            ? $registry->all()->where('slug', $this->argument('slug'))
            : $registry->all();

        if ($projects->isEmpty()) {
            $this->error('No projects found in '.config('muster.registry'));

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($projects as $p) {
            $this->line("<options=bold>{$p->name}</> ({$p->slug}, ".basename($p->file).')');
            foreach ($p->problems as $problem) {
                $this->line("  <fg=yellow>registry:</> {$problem}");
                $failed++;
            }
            foreach ($p->widgets as $i => $w) {
                $r = $sources->run($p, $w);
                if ($r['error']) {
                    $this->line("  <fg=red>✗</> #{$i} {$w['type']}: {$r['error']}");
                    $failed++;
                } else {
                    $this->line("  <fg=green>✓</> #{$i} {$w['type']}");
                }
            }
        }

        $failed ? $this->warn("{$failed} problem(s).") : $this->info('All good.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
