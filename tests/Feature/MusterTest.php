<?php

namespace Tests\Feature;

use App\Muster\Markdown;
use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Tests\TestCase;

class MusterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'muster.registry' => base_path('tests/fixtures/registry'),
            // Never touch the real Google account or ntfy topic from tests.
            'muster.google.token_file' => sys_get_temp_dir().'/muster-test-no-token',
            'muster.ntfy.topic' => 'test-topic',
            'muster.ntfy.server' => 'https://ntfy.test',
        ]);
        // Fixture paths are relative to the repo root.
        chdir(base_path());
    }

    private function project(string $slug)
    {
        $p = app(ProjectRegistry::class)->find($slug);
        // Resolve the relative fixture path the same way a real `~/...` path would be.
        return new \App\Muster\Project($p->slug, $p->name, $p->group, $p->color, $p->order, $p->status,
            $p->description, base_path('tests/fixtures/proj'), $p->links, $p->widgets, $p->file, $p->problems);
    }

    public function test_pages_render(): void
    {
        $this->get('/')->assertOk()->assertSee('Sample');
        $this->get('/p/sample')->assertOk();
        $this->get('/settings')->assertOk()->assertSee('broken.yml');
        $this->get('/p/missing')->assertNotFound();
    }

    public function test_unknown_host_is_refused(): void
    {
        $this->get('http://evil.example/')->assertForbidden();
    }

    public function test_doc_viewer_stays_inside_the_project(): void
    {
        $this->get('/p/broken/doc?f=../../.env')->assertNotFound();
    }

    public function test_registry_reports_problems(): void
    {
        $broken = app(ProjectRegistry::class)->find('broken');
        $this->assertCount(2, $broken->problems);
        $this->assertSame([], $broken->widgets);
    }

    public function test_recent_files_is_only_the_fallback(): void
    {
        $dir = sys_get_temp_dir().'/muster-test-registry-'.getmypid();
        @mkdir($dir);
        file_put_contents("{$dir}/bare.yml", "name: Bare\npath: tests/fixtures/proj\n");
        file_put_contents("{$dir}/both.yml", "name: Both\npath: tests/fixtures/proj\nwidgets:\n  - type: git\n  - type: recent-files\n");
        $registry = app(ProjectRegistry::class);

        $bare = $registry->load("{$dir}/bare.yml");
        $this->assertSame([['type' => 'recent-files']], $bare->widgets);
        $this->assertSame([], $bare->problems);

        $both = $registry->load("{$dir}/both.yml");
        $this->assertSame(['git'], array_column($both->widgets, 'type'));
        $this->assertCount(1, $both->problems);

        array_map('unlink', glob("{$dir}/*.yml"));
        rmdir($dir);
    }

    public function test_table_parser_is_not_split_by_utf8_bytes(): void
    {
        // "Å" is C3 85; a non-/u \R split treats 0x85 as a line break.
        $md = "| a | b |\n|---|---|\n| Å | 1 |\n| x | 2 |\n";
        $this->assertCount(2, Markdown::tables($md)[0]['rows']);
    }

    public function test_career_ops_counts_statuses(): void
    {
        $p = $this->project('sample');
        $r = app(SourceFactory::class)->run($p, $p->widgets[0]);

        $this->assertNull($r['error']);
        $this->assertSame(1, $r['data']['counts']['Applied']);
        $this->assertSame(1, $r['data']['counts']['Rejected']);
        $this->assertSame(1, $r['data']['counts']['Interview']);
        $this->assertSame(2, $r['data']['live']);
        $this->assertSame('Initech', $r['data']['interviews'][0]['company']);
    }

    public function test_checklist_progress_and_overdue(): void
    {
        $p = $this->project('sample');
        $d = app(SourceFactory::class)->run($p, $p->widgets[1])['data'];

        $this->assertSame([3, 1, 33], [$d['total'], $d['done'], $d['percent']]);
        $this->assertSame('Second thing', $d['next']['title']);
        $this->assertTrue($d['next']['overdue']);
        $this->assertSame(1, $d['overdue']);
        $this->assertSame('Third thing', $d['sections'][1]['items'][1]['title']);
    }

    public function test_docs_lists_markdown_by_folder_in_name_order(): void
    {
        $p = $this->project('sample');
        $r = app(SourceFactory::class)->run($p, ['type' => 'docs', 'exclude' => ['data']]);

        $this->assertNull($r['error']);
        $d = $r['data'];
        // Agent files are counted apart; an agent-only folder (.claude) comes last.
        $this->assertSame([5, 3], [$d['count'], $d['hidden']]);
        $this->assertSame(['', 'notes', '.claude'], array_column($d['groups'], 'folder'));
        $this->assertSame([false, false, true], array_column($d['groups'], 'agent'));
        $this->assertSame(['AGENTS.md', 'CHECK.md', 'NEXT.md'], array_column($d['groups'][0]['files'], 'path'));
        $this->assertSame([true, false, false], array_column($d['groups'][0]['files'], 'agent'));
        $this->assertSame('agents/helper.md', $d['groups'][2]['files'][0]['path']);
        // Natural order, and files in the folder itself before its subfolders.
        $notes = $d['groups'][1]['files'];
        $this->assertSame(['2-beta.md', '10-gamma.md', 'CLAUDE.md', 'sub/deep.md'], array_column($notes, 'path'));
        $this->assertSame(['Beta plan', null, 'Notes for agents', 'Deep note'], array_column($notes, 'title'));
        $this->assertSame('notes/sub/deep.md', $notes[3]['link']);
        $this->assertNotSame('notes/CLAUDE.md', $d['newest']['link'] ?? null);

        // A widget pointed at a subfolder still links from the project root.
        $sub = app(SourceFactory::class)->run($p, ['type' => 'docs', 'path' => 'notes'])['data'];
        $this->assertSame('notes/2-beta.md', $sub['groups'][0]['files'][0]['link']);

        $card = view('sources.docs', ['data' => $d, 'options' => [], 'project' => $p, 'mode' => 'card'])->render();
        $this->assertStringContainsString('5 docs in 1 folder', $card);
        $full = view('sources.docs', ['data' => $d, 'options' => [], 'project' => $p, 'mode' => 'full'])->render();
        $this->assertStringContainsString('Beta plan', $full);
        $this->assertSame(4, substr_count($full, 'agent-item'), 'AGENTS.md, notes/CLAUDE.md, the .claude folder and its file');
        $this->assertStringContainsString('Show all', view('sources.docs-header', ['data' => $d, 'options' => [], 'project' => $p])->render());
    }

    public function test_docs_with_media_lists_other_files_after_the_docs(): void
    {
        $p = $this->project('sample');
        $d = app(SourceFactory::class)->run($p, ['type' => 'docs', 'media' => true, 'labels' => ['data' => 'Data files']])['data'];

        $top = collect($d['groups'])->firstWhere('folder', '');
        // leads.csv is media: listed after every doc in its folder, with no heading.
        $this->assertSame('leads.csv', last($top['files'])['path']);
        $this->assertSame(['csv', null], [last($top['files'])['ext'], last($top['files'])['title']]);
        $data = collect($d['groups'])->firstWhere('folder', 'data');
        $this->assertSame(['applications.md', 'status-log.tsv'], array_column($data['files'], 'path'));

        $full = view('sources.docs', ['data' => $d, 'options' => [], 'project' => $p, 'mode' => 'full'])->render();
        $this->assertStringContainsString('Data files', $full);
        $this->assertStringContainsString(e(route('file', ['slug' => 'sample', 'f' => 'leads.csv', 'v' => last($top['files'])['mtime']])), $full);
        $this->assertStringContainsString('target="_blank"', $full);
        $this->assertStringContainsString('files in', view('sources.docs', ['data' => $d, 'options' => [], 'project' => $p, 'mode' => 'card'])->render());

        // Without media, the same folder lists markdown only.
        $plain = app(SourceFactory::class)->run($p, ['type' => 'docs'])['data'];
        $this->assertNotContains('leads.csv', array_column(collect($plain['groups'])->firstWhere('folder', '')['files'], 'path'));
    }

    public function test_doc_viewer_links_to_other_docs_in_the_folder(): void
    {
        $this->get('/p/sample/doc?f=notes/2-beta.md')->assertOk()
            ->assertSee('Beta plan')
            ->assertSee('10-gamma.md')
            ->assertSee('Next →', false)
            ->assertDontSee('← Prev', false)
            ->assertDontSee('deep.md');
        $this->get('/p/sample/doc?f=notes/sub/deep.md')->assertOk()->assertDontSee('Next →', false);
    }

    public function test_plugins_are_off_until_listed(): void
    {
        config(['muster.plugins' => []]);
        $this->app->forgetInstance(SourceFactory::class);
        $this->app->forgetInstance(ProjectRegistry::class);

        $this->assertSame(['checklist', 'phases', 'git', 'endpoints', 'recent-files', 'docs', 'triage', 'pinned', 'files'], app(SourceFactory::class)->types());
        $problems = app(ProjectRegistry::class)->find('sample')->problems;
        $this->assertContains('Widget #0 (`career-ops`) needs the career-ops plugin: add it to MUSTER_PLUGINS in .env.', $problems);

        $this->get('/settings')->assertOk()->assertDontSee('Connect Google')->assertSee('Plugins on: none');
        $this->get('/google/connect')->assertNotFound();
    }
}
