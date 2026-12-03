<?php

namespace Tests\Feature;

use App\Muster\Project;
use App\Muster\SourceFactory;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class ChecklistEditTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-check-'.uniqid();
        File::copyDirectory(base_path('tests/fixtures/proj'), $this->tmp);
        config(['muster.task_log' => $this->tmp.'/task-log.jsonl']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function widget(string $file, array $extra = []): array
    {
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'checklist', 'file' => $file] + $extra], '');
        $sources = app(SourceFactory::class);

        return [$project, $sources->options($project, $project->widgets[0]), $sources->make('checklist')];
    }

    private function item(array $w, string $title): array
    {
        [$project, $options, $source] = $w;

        return collect($source->snapshot($project, $options)['sections'])->flatMap(fn ($s) => $s['items'])->first(fn ($i) => str_starts_with($i['title'], $title));
    }

    private function toggle(array $w, string $title, array $payload = []): string
    {
        [$project, $options, $source] = $w;
        $item = $this->item($w, $title);

        return $source->act($project, $options, 'toggle', ['line' => $item['line'], 'hash' => $item['hash']] + $payload);
    }

    public function test_checkbox_item_gets_ticked_with_date_and_note_after_its_title(): void
    {
        $w = $this->widget('CHECK.md', ['reminder' => 'Tick the other one too.']);
        $original = file_get_contents($this->tmp.'/CHECK.md');

        $msg = $this->toggle($w, 'Book a venue', ['done' => true, 'date' => '2026-12-01', 'note' => 'conf #A12 (call)']);
        $this->assertSame('Done: Book a venue (Dec 1, conf #A12 call). Tick the other one too.', $msg);
        $this->assertStringContainsString("- [x] **Book a venue.** (2026-12-01, conf #A12 call) Agenda: dates, catering.\n", file_get_contents($this->tmp.'/CHECK.md'));

        $item = $this->item($w, 'Book a venue');
        $this->assertTrue($item['done']);
        $this->assertSame(['2026-12-01', 'conf #A12 call'], [$item['done_on'], $item['note']]);
        $this->assertSame('Agenda: dates, catering.', $item['detail']);

        $this->assertSame('Reopened: Book a venue', $this->toggle($w, 'Book a venue', ['done' => false]));
        $this->assertSame($original, file_get_contents($this->tmp.'/CHECK.md'));
        $this->assertCount(2, file($this->tmp.'/task-log.jsonl'));
    }

    public function test_untitled_sub_item_gets_the_date_at_the_end_and_keeps_its_indent(): void
    {
        $w = $this->widget('CHECK.md');
        $this->toggle($w, 'Compare quotes', ['done' => true, 'date' => '2026-12-02']);
        $this->assertStringContainsString("  - [x] Compare quotes: [example.com](https://example.com) for the list. (2026-12-02)\n", file_get_contents($this->tmp.'/CHECK.md'));
        $this->assertSame(1, $this->item($w, 'Compare quotes')['indent']);
    }

    public function test_strikethrough_item_follows_the_next_steps_convention_and_round_trips(): void
    {
        $w = $this->widget('NEXT.md');
        $original = file_get_contents($this->tmp.'/NEXT.md');

        $this->toggle($w, 'Second thing', ['done' => true, 'date' => '2026-12-02']);
        $this->assertStringContainsString("2. ~~**Second thing.** Some detail. Target 2020-01-01.~~ (done 2026-12-02)\n", file_get_contents($this->tmp.'/NEXT.md'));
        $item = $this->item($w, 'Second thing');
        $this->assertTrue($item['done']);
        $this->assertFalse($item['overdue']);
        $this->assertSame('2026-12-02', $item['done_on']);

        $this->toggle($w, 'Second thing', ['done' => false]);
        $this->assertSame($original, file_get_contents($this->tmp.'/NEXT.md'));
    }

    public function test_a_stale_page_is_refused_instead_of_editing_the_wrong_line(): void
    {
        [$project, $options, $source] = $w = $this->widget('CHECK.md');
        $item = $this->item($w, 'Book a venue');
        file_put_contents($this->tmp.'/CHECK.md', str_replace('Agenda:', 'Agenda (edited):', file_get_contents($this->tmp.'/CHECK.md')));

        $this->expectException(RuntimeException::class);
        $source->act($project, $options, 'toggle', ['line' => $item['line'], 'hash' => $item['hash'], 'done' => true]);
    }

    public function test_the_widget_button_ticks_the_item_and_refreshes_the_page(): void
    {
        File::ensureDirectoryExists($this->tmp.'/registry');
        file_put_contents($this->tmp.'/registry/biz.yml', "name: Biz\npath: {$this->tmp}\nwidgets:\n  - type: checklist\n    file: CHECK.md\n");
        config(['muster.registry' => $this->tmp.'/registry']);
        $item = $this->item($this->widget('CHECK.md'), 'Book a venue');

        \Livewire\Livewire::test(\App\Livewire\Widget::class, ['slug' => 'biz', 'index' => 0, 'mode' => 'full'])
            ->call('act', 'toggle', ['line' => $item['line'], 'hash' => $item['hash'], 'done' => true, 'date' => '2026-12-02', 'note' => ''])
            ->assertSet('flash.ok', true)
            ->assertSet('flash.message', 'Done: Book a venue (Dec 2)')
            ->assertDispatched('project-data-changed')
            ->assertSee('✓ Dec 2');

        $this->assertStringContainsString('- [x] **Book a venue.** (2026-12-02) Agenda', file_get_contents($this->tmp.'/CHECK.md'));
    }

    public function test_a_glob_shows_one_group_per_file_and_runs_the_after_command(): void
    {
        File::copyDirectory(base_path('tests/fixtures/phases'), $this->tmp);
        $after = [PHP_BINARY, '-r', 'file_put_contents("after-ran", "ok");'];
        $w = $this->widget('phases/*.md', ['after' => $after]);
        [$project, $options, $source] = $w;

        $data = $source->snapshot($project, $options);
        $this->assertSame(['P0: Start', 'P1: Build'], array_column($data['sections'], 'name'));
        $this->assertSame([true, false], array_column($data['sections'], 'folded'));
        $this->assertSame('Pick a logo', $data['next']['title']);
        $this->assertSame('phases/P1-build.md', $data['next']['file']);

        $item = $this->item($w, 'Pick a logo');
        $msg = $source->act($project, $options, 'toggle', ['line' => $item['line'], 'hash' => $item['hash'], 'file' => $item['file'], 'done' => true, 'date' => '2026-12-03']);
        $this->assertSame('Done: Pick a logo (Dec 3)', $msg);
        $this->assertStringContainsString("- [x] Pick a logo (2026-12-03)\n- [ ] Build post pages", file_get_contents($this->tmp.'/phases/P1-build.md'));
        $this->assertFileExists($this->tmp.'/after-ran');

        // A file outside the glob is refused, even with a matching hash.
        $this->expectExceptionMessage("isn't part of this checklist");
        $source->act($project, $options, 'toggle', ['line' => 5, 'hash' => sha1('- [ ] **Book a venue.** Agenda: dates, catering.'), 'file' => 'CHECK.md', 'done' => true]);
    }

    public function test_a_failing_after_command_is_reported_and_the_tick_is_kept(): void
    {
        $w = $this->widget('CHECK.md', ['after' => [PHP_BINARY, '-r', 'fwrite(STDERR, "board broke\n"); exit(3);']]);
        $msg = $this->toggle($w, 'Book a venue', ['done' => true, 'date' => '2026-12-03']);
        $this->assertStringContainsString('The file is saved, but', $msg);
        $this->assertStringContainsString('failed: board broke', $msg);
        $this->assertTrue($this->item($w, 'Book a venue')['done']);
    }

    public function test_bad_dates_and_read_only_widgets_are_refused(): void
    {
        $w = $this->widget('CHECK.md');
        try {
            $this->toggle($w, 'Book a venue', ['done' => true, 'date' => '2026-02-30']);
            $this->fail('accepted an impossible date');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Not a date', $e->getMessage());
        }

        $this->expectExceptionMessage('read-only');
        $this->toggle($this->widget('CHECK.md', ['editable' => false]), 'Book a venue', ['done' => true]);
    }
}
