<?php

namespace Tests\Feature;

use App\Muster\Project;
use App\Muster\SourceFactory;
use App\Muster\Triage\Browse;
use App\Muster\Triage\Table;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class TriageTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-triage-'.uniqid();
        File::copyDirectory(base_path('tests/fixtures/proj'), $this->tmp);
        config(['muster.task_log' => $this->tmp.'/task-log.jsonl']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function widget(array $extra = []): array
    {
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'triage', 'file' => 'leads.csv'] + $extra], '');
        $sources = app(SourceFactory::class);

        return [$project, $sources->options($project, $project->widgets[0]), $sources->make('triage')];
    }

    public function test_layout_guesses_key_columns_detail_badges_and_types(): void
    {
        $t = Table::read($this->tmp.'/leads.csv');
        $this->assertSame('Name', $t->header[0], 'BOM stripped');
        $l = $t->layout();

        $this->assertSame('Name', $l['key']);
        $this->assertSame(['Name', 'Stage', 'Value', 'Next contact'], $l['columns']);
        $this->assertSame(['Notes'], $l['detail']);
        $this->assertSame(['Owner'], $l['other'], 'a column with one value everywhere is left out');
        $this->assertSame(['Stage'], $l['badge']);
        $this->assertSame(['number', 'date'], [$l['types']['Value'], $l['types']['Next contact']]);

        $this->expectException(RuntimeException::class);
        $t->layout(['columns' => ['Name', 'Nope']]);
    }

    public function test_browse_searches_filters_and_sorts_by_type(): void
    {
        [$project, $options, $source] = $this->widget();
        $d = $source->snapshot($project, $options);
        $types = $d['layout']['types'];
        $names = fn ($ui) => array_map(fn ($r) => $r['key'], Browse::apply($d['rows'], $ui, $types)['rows']);

        $this->assertSame(['Delta', 'Beta Co', 'Acme', 'gamma labs'], $names(['sort' => 'Value']), '$900 < $3k < $12,000 < 250000');
        $this->assertSame(['Delta', 'Acme', 'Beta Co', 'gamma labs'], $names(['sort' => 'Next contact', 'dir' => 'desc']), 'blank date last either way');
        $this->assertSame(['Acme', 'Beta Co', 'Delta', 'gamma labs'], $names(['sort' => 'Name']), 'case-insensitive');
        $this->assertSame(['Acme', 'gamma labs'], $names(['q' => 'LEAD platform']));
        $this->assertSame(['Acme', 'Beta Co', 'gamma labs', 'Delta'], $names(['sort' => 'nonsense']), 'unknown sort falls back to file order');

        $this->assertSame(['sort' => 'Value', 'dir' => 'desc'], Browse::nextSort(['sort' => 'Value', 'dir' => 'asc'], 'Value'));
        $this->assertSame(['sort' => '', 'dir' => 'asc'], Browse::nextSort(['sort' => 'Value', 'dir' => 'desc'], 'Value'));
    }

    public function test_flags_save_beside_the_file_and_drive_filters(): void
    {
        [$project, $options, $source] = $this->widget();
        $csv = file_get_contents($this->tmp.'/leads.csv');

        $this->assertSame('', $source->act($project, $options, 'flag', ['key' => 'Acme', 'flag' => 'important']));
        $source->act($project, $options, 'flag', ['key' => 'Delta', 'flag' => 'discard']);
        $source->act($project, $options, 'flag', ['key' => 'Beta Co', 'flag' => 'unlikely']);
        $source->act($project, $options, 'flag', ['key' => 'Beta Co', 'flag' => '']);

        $this->assertSame($csv, file_get_contents($this->tmp.'/leads.csv'), 'the table file is never written');
        $state = json_decode(file_get_contents($this->tmp.'/leads.csv.triage.json'), true);
        $this->assertSame(['Acme', 'Delta'], array_keys($state['flags']));
        $this->assertCount(4, file($this->tmp.'/task-log.jsonl'));

        $d = $source->snapshot($project, $options);
        $b = Browse::apply($d['rows'], [], $d['layout']['types']);
        $this->assertSame(['all' => 3, 'untriaged' => 2, 'important' => 1, 'possibility' => 0, 'unlikely' => 0, 'discard' => 1], $b['counts']);
        $this->assertNotContains('Delta', array_column($b['rows'], 'key'), 'All hides discarded rows');
        $this->assertSame(['Delta'], array_column(Browse::apply($d['rows'], ['show' => 'discard'], $d['layout']['types'])['rows'], 'key'));
        $flagOrder = array_column(Browse::apply($d['rows'], ['show' => 'all', 'sort' => Browse::FLAG_COLUMN], $d['layout']['types'])['rows'], 'key');
        $this->assertSame('Acme', $flagOrder[0]);

        $html = view('sources.triage', ['data' => $d, 'options' => $options, 'project' => $project, 'mode' => 'full', 'ui' => ['show' => 'all']])->render();
        $this->assertStringContainsString('2 of 4 triaged', $html);
        $this->assertStringContainsString('Also searchable: Owner', $html);
        $this->assertStringContainsString('1 important', view('sources.triage', ['data' => $d, 'options' => $options, 'project' => $project, 'mode' => 'card', 'ui' => []])->render());
    }

    public function test_actions_refuse_unknown_rows_flags_and_read_only_lists(): void
    {
        [$project, $options, $source] = $this->widget();
        foreach ([['key' => 'Nobody', 'flag' => 'important'], ['key' => 'Acme', 'flag' => 'urgent']] as $payload) {
            try {
                $source->act($project, $options, 'flag', $payload);
                $this->fail('accepted '.json_encode($payload));
            } catch (RuntimeException) {
            }
        }
        [$project, $options, $source] = $this->widget(['editable' => false]);
        $this->expectExceptionMessage('read-only');
        $source->act($project, $options, 'flag', ['key' => 'Acme', 'flag' => 'important']);
    }

    public function test_import_copies_into_the_project_and_prints_a_widget(): void
    {
        config(['muster.registry' => base_path('tests/fixtures/registry')]);
        chdir(base_path());
        $dest = base_path('tests/fixtures/proj/imports/leads.csv');
        try {
            $this->artisan('muster:import-table', ['source' => $this->tmp.'/leads.csv', 'slug' => 'sample'])
                ->expectsOutputToContain('Imported 4 rows, 6 columns to imports/leads.csv')
                ->expectsOutputToContain('key: Name')
                ->assertSuccessful();
            $this->assertFileEquals($this->tmp.'/leads.csv', $dest);
            $this->artisan('muster:import-table', ['source' => $this->tmp.'/leads.csv', 'slug' => 'sample'])->assertFailed();
        } finally {
            File::deleteDirectory(dirname($dest));
        }
    }
}
