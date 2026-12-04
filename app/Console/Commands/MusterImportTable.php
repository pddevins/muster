<?php

namespace App\Console\Commands;

use App\Muster\ProjectRegistry;
use App\Muster\Triage\Table;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

#[Signature('muster:import-table
    {source : A .csv, .tsv, .xlsx, .xls or .ods file}
    {slug : The project to import into}
    {dest? : Path inside the project (default: imports/<name>.csv)}
    {--force : Replace a file that is already there}')]
#[Description('Copy a spreadsheet into a project as CSV and print a triage widget for it')]
class MusterImportTable extends Command
{
    public function handle(ProjectRegistry $registry): int
    {
        $source = (string) $this->argument('source');
        $project = $registry->find((string) $this->argument('slug'));
        if (! $project || ! $project->pathExists()) {
            $this->error('No project with a folder named '.$this->argument('slug'));

            return self::FAILURE;
        }
        if (! is_file($source)) {
            $this->error("Not a file: {$source}");

            return self::FAILURE;
        }

        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        $name = pathinfo($source, PATHINFO_FILENAME);
        $outExt = $ext === 'tsv' ? 'tsv' : 'csv';
        $rel = ltrim((string) ($this->argument('dest') ?? "imports/{$name}.{$outExt}"), '/');
        $root = realpath($project->path);
        $dest = $root.'/'.$rel;
        if (str_contains($rel, '..') || ! preg_match('/\.(csv|tsv)$/i', $rel)) {
            $this->error('The destination must be a .csv or .tsv path inside the project.');

            return self::FAILURE;
        }
        if (is_file($dest) && ! $this->option('force')) {
            $this->error("{$rel} already exists. Use --force to replace it (saved flags are kept, by key).");

            return self::FAILURE;
        }
        @mkdir(dirname($dest), 0755, true);

        if (in_array($ext, ['csv', 'tsv', 'txt'], true)) {
            copy($source, $dest);
        } elseif (in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
            if (! $this->convert($source, $dest)) {
                return self::FAILURE;
            }
        } else {
            $this->error("Can't import .{$ext}. Use .csv, .tsv, .xlsx, .xls or .ods.");

            return self::FAILURE;
        }

        $table = Table::read($dest);
        $layout = $table->layout();
        $this->info('Imported '.count($table->rows).' rows, '.count($table->header)." columns to {$rel}");
        if ($layout['key'] === null) {
            $this->warn('No column is unique on every row, so flags key on a hash of the whole row: editing a row loses its flag. Add an ID column if you can.');
        }

        $widget = array_filter([
            'type' => 'triage',
            'title' => $name,
            'file' => $rel,
            'key' => $layout['key'],
            'columns' => $layout['columns'],
            'detail' => $layout['detail'] ?: null,
            'badge' => $layout['badge'] ?: null,
            'wide' => true,
        ], fn ($v) => $v !== null);
        $this->line("\nAdd this under `widgets:` in ".basename($project->file).' (these are guesses; edit them):');
        $lines = explode("\n", rtrim(Yaml::dump($widget, 1, 2)));
        foreach ($lines as $i => $line) {
            $this->line(($i === 0 ? '  - ' : '    ').$line);
        }
        if ($layout['other']) {
            $this->line('Not shown, still searchable: '.implode(', ', $layout['other']));
        }

        return self::SUCCESS;
    }

    /** First sheet to CSV with LibreOffice, UTF-8, comma-separated. */
    private function convert(string $source, string $dest): bool
    {
        $bin = trim((string) Process::run('command -v soffice || command -v libreoffice')->output());
        if ($bin === '') {
            $this->error('Converting spreadsheets needs LibreOffice (soffice). Export the sheet as CSV instead.');

            return false;
        }
        $tmp = sys_get_temp_dir().'/muster-import-'.uniqid();
        mkdir($tmp);
        // A private profile, so a LibreOffice window that's already open doesn't swallow the job.
        $run = Process::timeout(120)->run([$bin, '-env:UserInstallation=file://'.$tmp.'/profile', '--headless',
            '--convert-to', 'csv:Text - txt - csv (StarCalc):44,34,76', '--outdir', $tmp, $source]);
        $out = $tmp.'/'.pathinfo($source, PATHINFO_FILENAME).'.csv';
        if (! $run->successful() || ! is_file($out)) {
            $this->error('LibreOffice could not convert it: '.trim($run->errorOutput() ?: $run->output()));

            return false;
        }
        copy($out, $dest);   // not rename: /tmp is often another filesystem
        Process::run(['rm', '-rf', $tmp]);

        return true;
    }
}
