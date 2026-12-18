<?php

namespace Tests\Feature;

use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PinnedFilesTest extends TestCase
{
    private string $tmp;

    /** A 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-pinned-'.uniqid();
        mkdir("{$this->tmp}/registry", 0700, true);
        mkdir("{$this->tmp}/hunt/city/notes", 0700, true);
        file_put_contents("{$this->tmp}/hunt/city/01.png", base64_decode(self::PNG));
        file_put_contents("{$this->tmp}/hunt/city/Verse 1.txt", "Look north at the wing\nAnd dig\n");
        file_put_contents("{$this->tmp}/hunt/city/theories.md", "# Theories\n\nThe wing is a building.\n");
        file_put_contents("{$this->tmp}/hunt/city/notes/map.pdf", '%PDF-1.4');
        file_put_contents("{$this->tmp}/hunt/city/AGENTS.md", "# Agent notes\n");
        file_put_contents("{$this->tmp}/hunt/city/script.sh", "echo hi\n");
        file_put_contents("{$this->tmp}/secret.png", base64_decode(self::PNG));

        $this->write('hunt-city', <<<YML
            name: City
            path: {$this->tmp}/hunt/city
            widgets:
              - type: pinned
                files: [01.png, "Verse 1.txt"]
                fold: false
                card: true
              - type: files
                exclude: [01.png, "Verse 1.txt"]
            YML);
        config([
            'muster.registry' => "{$this->tmp}/registry",
            'muster.google.token_file' => "{$this->tmp}/no-token",
            'muster.ntfy.topic' => 'test-topic',
            'muster.ntfy.server' => 'https://ntfy.test',
        ]);
        chdir(base_path());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_pinned_shows_images_and_text_inline(): void
    {
        $p = app(ProjectRegistry::class)->find('hunt-city');
        $r = app(SourceFactory::class)->run($p, $p->widgets[0]);

        $this->assertNull($r['error']);
        [$image, $verse] = $r['data']['items'];
        $this->assertSame(['image', '01.png'], [$image['kind'], $image['link']]);
        $this->assertSame(['text', "Look north at the wing\nAnd dig\n"], [$verse['kind'], $verse['text']]);

        $bad = app(SourceFactory::class)->run($p, ['type' => 'pinned', 'files' => ['missing.jpg']]);
        $this->assertStringContainsString('File not found: missing.jpg', $bad['error']);
    }

    public function test_files_lists_the_rest_without_agent_files(): void
    {
        $p = app(ProjectRegistry::class)->find('hunt-city');
        $r = app(SourceFactory::class)->run($p, $p->widgets[1]);

        $this->assertNull($r['error']);
        $this->assertSame(['notes/map.pdf', 'script.sh', 'theories.md'], array_column($r['data']['files'], 'path'));
        $links = array_column($r['data']['files'], 'link', 'path');
        $this->assertNull($links['script.sh']);
        $this->assertSame('notes/map.pdf', $links['notes/map.pdf']);
    }

    public function test_file_route_serves_viewable_files_inside_the_project_only(): void
    {
        $this->get('/p/hunt-city/file?f=01.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/p/hunt-city/file?f=01.png&preview=1')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/p/hunt-city/file?f=Verse%201.txt')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->get('/p/hunt-city/file?f=../../secret.png')->assertNotFound();
        $this->get('/p/hunt-city/file?f=script.sh')->assertNotFound();
        $this->get('/p/hunt-city/file?f=nope.png')->assertNotFound();
    }

    private function write(string $slug, string $yaml): void
    {
        file_put_contents("{$this->tmp}/registry/{$slug}.yml", $yaml);
        app(ProjectRegistry::class)->forget();
    }
}
