<?php

namespace Tests\Feature;

use App\Livewire\Overview;
use App\Livewire\ProjectPage;
use App\Muster\ProjectRegistry;
use App\Muster\ProjectStatus;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ArchiveTest extends TestCase
{
    private string $tmp;

    /** Message ids the fake Gmail lists. */
    private array $mailIds = ['m1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-archive-'.uniqid();
        mkdir("{$this->tmp}/registry", 0700, true);
        config([
            'muster.registry' => "{$this->tmp}/registry",
            'muster.task_log' => "{$this->tmp}/task-log.jsonl",
            'muster.google.token_file' => "{$this->tmp}/no-token",
            'muster.ntfy.topic' => 'test-topic',
            'muster.ntfy.server' => 'https://ntfy.test',
            'muster.ntfy.alerts' => true,
            'muster.ntfy.state_file' => "{$this->tmp}/alert-state.json",
        ]);
        chdir(base_path());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_archive_and_unarchive_change_only_the_status_line(): void
    {
        $original = "name: Lab\n# keep me\nstatus: active          # active | paused | archived\ngroup: Home\nwidgets:\n  - type: endpoints\n    status: ignored\n    endpoints:\n      - { name: Box, url: \"http://box.test\" }\n";
        $file = $this->write('lab', $original);

        app(ProjectStatus::class)->archive($this->find('lab'));
        $this->assertSame(str_replace('status: active          #', 'status: archived          #', $original), file_get_contents($file));
        $this->assertSame('archived', $this->find('lab')->status);
        $this->assertFalse(app(ProjectRegistry::class)->visible()->contains('slug', 'lab'));

        app(ProjectStatus::class)->unarchive($this->find('lab'));
        $this->assertSame($original, file_get_contents($file));

        $log = array_map(fn ($l) => json_decode($l, true), file("{$this->tmp}/task-log.jsonl", FILE_IGNORE_NEW_LINES));
        $this->assertCount(2, $log);
        $this->assertSame(['lab', 3, 'status: archived'], [$log[0]['project'], $log[0]['line'], $log[0]['after']]);
    }

    public function test_archive_adds_a_status_line_after_name_when_there_is_none(): void
    {
        $file = $this->write('bare', "name: Bare\ngroup: Misc\n");

        app(ProjectStatus::class)->archive($this->find('bare'));

        $this->assertSame("name: Bare\nstatus: archived\ngroup: Misc\n", file_get_contents($file));
    }

    public function test_a_file_with_two_status_lines_is_left_alone(): void
    {
        // Duplicate keys don't parse, so the file is refused before anything is written.
        $file = $this->write('dup', "name: Dup\nstatus: active\nstatus: paused\n");

        try {
            app(ProjectStatus::class)->archive(app(ProjectRegistry::class)->load($file));
            $this->fail('Expected a refusal.');
        } catch (RuntimeException) {
            $this->assertSame("name: Dup\nstatus: active\nstatus: paused\n", file_get_contents($file));
        }
    }

    public function test_project_page_archives_and_overview_lists_and_unarchives(): void
    {
        $file = $this->write('lab', "name: Lab\ngroup: Home\n");

        Livewire::test(ProjectPage::class, ['slug' => 'lab'])
            ->assertSee('Archive')
            ->call('archive')
            ->assertRedirect(route('project', 'lab'));
        $this->assertStringContainsString('status: archived', file_get_contents($file));

        app(ProjectRegistry::class)->forget();
        Livewire::test(Overview::class)
            ->assertSee('Archived (1)')
            ->assertSee('Unarchive')
            ->call('unarchive', 'lab')
            ->assertRedirect(route('home'));
        $this->assertStringContainsString('status: active', file_get_contents($file));
    }

    public function test_archiving_silences_alerts_without_a_recovery_message(): void
    {
        $this->write('lab', "name: Lab\nwidgets:\n  - type: endpoints\n    endpoints:\n      - { name: Fakebox, url: \"http://fakebox.test\" }\n");
        config(['muster.ntfy.down_after' => 1]);
        Http::fake(fn (Request $r) => str_contains($r->url(), 'ntfy.test') ? Http::response('{}') : Http::failedConnection());

        $this->artisan('muster:alerts')->assertSuccessful();
        $this->assertCount(1, $this->sent());

        app(ProjectStatus::class)->archive($this->find('lab'));
        $this->artisan('muster:alerts')->assertSuccessful();
        $this->assertCount(1, $this->sent(), 'Archiving must not send "Service back" or anything else.');

        // Back from the archive and still down: it alerts again like a new problem.
        app(ProjectStatus::class)->unarchive($this->find('lab'));
        $this->artisan('muster:alerts')->assertSuccessful();
        $this->assertSame(['Service down: Fakebox isn\'t answering', 'Service down: Fakebox isn\'t answering'], array_map(fn ($r) => $r[0]['title'], $this->sent()));
    }

    public function test_the_digest_leaves_out_archived_projects(): void
    {
        $this->write('sample', "name: Sample\npath: tests/fixtures/proj\nwidgets:\n  - type: checklist\n    file: NEXT.md\n");
        $this->artisan('muster:digest --dry-run')->expectsOutputToContain('Sample: Second thing')->assertSuccessful();

        app(ProjectStatus::class)->archive($this->find('sample'));
        $this->artisan('muster:digest --dry-run')->doesntExpectOutputToContain('Sample:')->assertSuccessful();
    }

    public function test_mail_that_arrived_while_archived_is_not_alerted_after_unarchive(): void
    {
        if (! \App\Plugins\Plugins::on('google')) {
            $this->markTestSkipped('google plugin is off');
        }
        $this->fakeGmail();
        $this->write('jobs', "name: Jobs\nwidgets:\n  - type: gmail\n");

        $this->artisan('muster:alerts')->assertSuccessful(); // first run only records m1

        app(ProjectStatus::class)->archive($this->find('jobs'));
        $this->mailIds = ['m2', 'm1'];
        Cache::flush(); // Gmail results are cached between runs
        $this->artisan('muster:alerts')->assertSuccessful();
        app(ProjectStatus::class)->unarchive($this->find('jobs'));
        Cache::flush();
        $this->artisan('muster:alerts')->assertSuccessful();
        $this->assertCount(0, $this->sent(), 'm2 came in while archived: recorded, not alerted.');
        $this->assertContains('m2', json_decode(file_get_contents("{$this->tmp}/alert-state.json"), true)['gmail:seen']);

        $this->mailIds = ['m3', 'm2', 'm1'];
        Cache::flush();
        $this->artisan('muster:alerts')->assertSuccessful();
        $this->assertCount(1, $this->sent());
    }

    private function write(string $slug, string $yaml): string
    {
        file_put_contents($file = "{$this->tmp}/registry/{$slug}.yml", $yaml);
        app(ProjectRegistry::class)->forget();

        return $file;
    }

    private function find(string $slug)
    {
        app(ProjectRegistry::class)->forget();

        return app(ProjectRegistry::class)->find($slug);
    }

    private function sent(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'ntfy.test'))->values()->all();
    }

    private function fakeGmail(): void
    {
        config(['muster.google.token_file' => "{$this->tmp}/token.enc"]);
        file_put_contents("{$this->tmp}/token.enc", Crypt::encryptString(json_encode([
            'access_token' => 'fake', 'expires_at' => time() + 3600,
            'scope' => 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/calendar.readonly',
        ])));
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'ntfy.test')) {
                return Http::response('{}');
            }
            if (str_contains($r->url(), '/users/me/labels')) {
                return Http::response(['labels' => []]);
            }
            if (preg_match('#/messages/(m\d+)#', $r->url(), $m)) {
                return Http::response([
                    'id' => $m[1], 'threadId' => "t{$m[1]}", 'internalDate' => (string) (time() * 1000),
                    'snippet' => 'We would like to schedule an interview with you.',
                    'labelIds' => [],
                    'payload' => ['headers' => [
                        ['name' => 'From', 'value' => 'Acme Recruiting <jobs@acme.example>'],
                        ['name' => 'Subject', 'value' => "Interview invitation {$m[1]}"],
                    ]],
                ]);
            }

            return Http::response(['messages' => array_map(fn ($id) => ['id' => $id], $this->mailIds)]);
        });
    }
}
