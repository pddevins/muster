<?php

namespace Tests\Feature;

use App\Muster\Project;
use App\Muster\Search;
use App\Muster\SourceFactory;
use App\Plugins\Proxmox\ProxmoxSource;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class FeaturesTest extends TestCase
{
    private string $tmp;

    /** The one message the fake Gmail serves; connectFakeGoogle() replaces it. */
    private array $mail = [];

    private bool $faked = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-test-'.uniqid();
        File::copyDirectory(base_path('tests/fixtures/proj'), $this->tmp);
        config([
            'muster.registry' => base_path('tests/fixtures/registry'),
            'muster.google.token_file' => $this->tmp.'/no-token',
            'muster.ntfy.topic' => 'test-topic',
            'muster.ntfy.server' => 'https://ntfy.test',
            'muster.node' => 'node',
            'muster.ntfy.state_file' => $this->tmp.'/alert-state.json',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_proxmox_status_parses_and_flags_problems(): void
    {
        $json = json_decode(file_get_contents(base_path('tests/fixtures/proxmox-status.json')), true);
        $ok = ProxmoxSource::parse(json_encode($json), 30);
        $this->assertTrue($ok['configured']);
        $this->assertNotEmpty($ok['guests']);
        $this->assertSame([], $ok['problems']);

        $json['guests'][0]['status'] = 'stopped';
        $json['zfs']['pools'][0]['health'] = 'DEGRADED';
        $keys = array_column(ProxmoxSource::parse(json_encode($json), 30)['problems'], 'key');
        $this->assertContains('guest-down:'.$json['guests'][0]['vmid'], $keys);
        $this->assertContains('zfs:'.$json['zfs']['pools'][0]['name'], $keys);
    }

    public function test_gmail_rejection_flags_the_tracker_and_the_button_runs_set_status(): void
    {
        $this->connectFakeGoogle();
        copy(base_path('tests/fixtures/fake-set-status.mjs'), $this->tmp.'/set-status.mjs');

        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'gmail', 'tracker' => '.']], '');
        $sources = app(SourceFactory::class);
        $options = $sources->options($project, $project->widgets[0]);

        $data = $sources->run($project, $project->widgets[0])['data'];
        $m = $data['messages'][0];
        $this->assertSame('rejection', $m['signal']);
        $this->assertSame(1, $m['app']['id']);
        $this->assertTrue($m['mismatch']);
        $this->assertSame('Rejected', $m['suggest']);

        $msg = $sources->make('gmail')->act($project, $options, 'set-status', ['message' => 'm1']);
        $this->assertSame('#1 Acme: Applied → Rejected', $msg);
        $args = json_decode(file_get_contents($this->tmp.'/args.json'), true);
        $this->assertSame(['--row', '1', 'Rejected', '--source', 'reply-watch', '--on', '2026-11-30'], array_slice($args, 0, 7));

        // Unknown message ids are refused.
        $this->expectException(RuntimeException::class);
        $sources->make('gmail')->act($project, $options, 'set-status', ['message' => 'nope']);
    }

    public function test_alerts_wait_for_two_failures_then_announce_recovery(): void
    {
        config(['muster.registry' => base_path('tests/fixtures/registry-alerts'), 'muster.ntfy.down_after' => 2]);
        $up = false;
        Http::fake(function (Request $r) use (&$up) {
            if (str_contains($r->url(), 'ntfy.test')) {
                return Http::response('{}');
            }

            return $up ? Http::response('ok') : Http::failedConnection();
        });

        $this->artisan('muster:alerts')->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'ntfy.test'));

        $this->artisan('muster:alerts')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ntfy.test') && $r['title'] === 'Service down: Fakebox isn\'t answering');

        $this->artisan('muster:alerts')->assertSuccessful(); // still down: no repeat
        $up = true;
        $this->artisan('muster:alerts')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ntfy.test') && $r['title'] === 'Service back');
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'ntfy.test'))); // no repeat while still down
    }

    public function test_search_finds_markdown_by_content_and_name(): void
    {
        $results = app(Search::class)->run('Second thing');
        $this->assertSame('NEXT.md', $results['files'][0]['relative']);
        $this->assertStringContainsString('<mark>Second thing</mark>', $results['files'][0]['snippets'][0]['html']);

        $this->assertSame('Sample', app(Search::class)->run('sample')['projects'][0]['name']);
        $this->assertSame([], app(Search::class)->run('x')['files']);
    }

    public function test_digest_builds_without_google(): void
    {
        $this->artisan('muster:digest --dry-run')->expectsOutputToContain('JOB SEARCH')->assertSuccessful();
    }

    public function test_gmail_status_can_be_picked_and_unknown_states_are_refused(): void
    {
        $this->connectFakeGoogle();
        copy(base_path('tests/fixtures/fake-set-status.mjs'), $this->tmp.'/set-status.mjs');
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'gmail', 'tracker' => '.']], '');
        $sources = app(SourceFactory::class);
        $options = $sources->options($project, $project->widgets[0]);

        $this->assertContains('Discarded', $sources->run($project, $project->widgets[0])['data']['states']);

        $msg = $sources->make('gmail')->act($project, $options, 'set-status', ['message' => 'm1', 'status' => 'Discarded']);
        $this->assertSame('#1 Acme: Applied → Discarded', $msg);
        $this->assertSame('Discarded', json_decode(file_get_contents($this->tmp.'/args.json'), true)[2]);

        foreach (['Bogus', 'Applied'] as $bad) { // not a state; already the row's state
            try {
                $sources->make('gmail')->act($project, $options, 'set-status', ['message' => 'm1', 'status' => $bad]);
                $this->fail("{$bad} was accepted");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_gmail_closed_label_means_rejection(): void
    {
        // Wording that reads as an interview, and a company name that used to count as one.
        $this->connectFakeGoogle(snippet: 'Thanks for applying. Calendly is reviewing applications.', labels: ['Label_9']);
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'gmail', 'tracker' => '.', 'closed_label' => 'Jobs/Closed']], '');
        $m = app(SourceFactory::class)->run($project, $project->widgets[0])['data']['messages'][0];
        $this->assertSame('rejection', $m['signal']);
        $this->assertSame('Rejected', $m['suggest']);

        $this->assertNull(\App\Plugins\Google\GmailSource::classify('Calendly Senior Engineer Application'));
        $this->assertSame('interview', \App\Plugins\Google\GmailSource::classify('Book a time: calendly.com/acme/30min'));

    }

    public function test_gmail_leaves_a_discarded_row_alone_when_later_mail_arrives(): void
    {
        $tracker = $this->tmp.'/data/applications.md';
        file_put_contents($tracker, str_replace('| Applied |', '| Discarded |', file_get_contents($tracker)));
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'gmail', 'tracker' => '.']], '');
        $this->connectFakeGoogle(snippet: 'The next step is an interview you can complete at your convenience.');
        $m = app(SourceFactory::class)->run($project, $project->widgets[0])['data']['messages'][0];
        $this->assertSame('interview', $m['signal']);
        $this->assertFalse($m['mismatch']);
    }

    public function test_gmail_matching_ignores_company_names_used_in_job_titles(): void
    {
        // Another row's role makes "Acme" a title word, like Laravel in "Product Engineer (Laravel - Remote)".
        $tracker = $this->tmp.'/data/applications.md';
        file_put_contents($tracker, str_replace('| Globex | — | Lead |', '| Globex | — | Acme Integrations Lead |', file_get_contents($tracker)));
        $project = new Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'gmail', 'tracker' => '.']], '');

        foreach (['Product Engineer (Acme - Remote) - Hooli', 'Acme Developer at Hooli'] as $i => $subject) {
            \Illuminate\Support\Facades\Cache::flush();
            $this->connectFakeGoogle(from: 'Hooli Team <jobs@hooli.example>', subject: $subject, id: "m{$i}");
            $m = app(SourceFactory::class)->run($project, $project->widgets[0])['data']['messages'][0];
            $this->assertNull($m['app'], $subject);
        }

        // The sender still decides when it names the company, title word or not.
        \Illuminate\Support\Facades\Cache::flush();
        $this->connectFakeGoogle(from: 'no-reply@acme.example', subject: 'Update on your application', id: 'm9');
        $this->assertSame(1, app(SourceFactory::class)->run($project, $project->widgets[0])['data']['messages'][0]['app']['id']);
    }

    private function connectFakeGoogle(string $snippet = 'Unfortunately we have decided to move forward with other candidates.', array $labels = [],
        string $from = 'Acme Recruiting <jobs@acme.example>', string $subject = 'Your application to Acme', string $id = 'm1'): void
    {
        $this->mail = compact('snippet', 'labels', 'from', 'subject', 'id');
        if ($this->faked) {
            return; // Http::fake stacks stubs and the first one wins, so keep the one closure.
        }
        $this->faked = true;
        config(['muster.google.token_file' => $this->tmp.'/token.enc']);
        file_put_contents($this->tmp.'/token.enc', Crypt::encryptString(json_encode([
            'access_token' => 'fake', 'expires_at' => time() + 3600,
            'scope' => 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/calendar.readonly',
        ])));
        Http::fake(function (Request $r) {
            ['snippet' => $snippet, 'labels' => $labels, 'from' => $from, 'subject' => $subject, 'id' => $id] = $this->mail;
            if (str_contains($r->url(), '/users/me/labels')) {
                return Http::response(['labels' => [['id' => 'Label_9', 'name' => 'Jobs/Closed']]]);
            }
            if (str_contains($r->url(), "/messages/{$id}")) {
                return Http::response([
                    'id' => $id, 'threadId' => 't1', 'internalDate' => (string) (strtotime('2026-11-30 15:00:00 UTC') * 1000),
                    'snippet' => $snippet,
                    'labelIds' => $labels,
                    'payload' => ['headers' => [
                        ['name' => 'From', 'value' => $from],
                        ['name' => 'Subject', 'value' => $subject],
                    ]],
                ]);
            }

            return Http::response(['messages' => [['id' => $id]]]);
        });
    }
}
