<?php

namespace Tests\Feature;

use App\Muster\ProjectRegistry;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SubprojectsTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-sub-'.uniqid();
        mkdir("{$this->tmp}/registry", 0700, true);
        mkdir("{$this->tmp}/hunt/city", 0700, true);
        file_put_contents("{$this->tmp}/hunt/city/notes.md", "# Notes\n");

        $this->write('hunt', "name: Hunt\npath: {$this->tmp}/hunt\n");
        $this->write('hunt-city', <<<YML
            name: City
            parent: hunt
            path: {$this->tmp}/hunt/city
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

    public function test_sub_projects_nest_under_their_parent(): void
    {
        $registry = app(ProjectRegistry::class);

        $this->assertSame('hunt', $registry->find('hunt-city')->parent);
        $this->assertSame([], $registry->find('hunt-city')->problems);
        $this->assertSame(['hunt'], $registry->topLevel()->pluck('slug')->all());
        $this->assertSame(['hunt-city'], $registry->children('hunt')->pluck('slug')->all());
        $this->assertTrue($registry->visible()->contains('slug', 'hunt-city'));
    }

    public function test_a_bad_parent_is_reported_and_dropped(): void
    {
        $this->write('orphan', "name: Orphan\nparent: nowhere\n");
        $this->write('grandchild', "name: Grandchild\nparent: hunt-city\n");
        $this->write('self', "name: Self\nparent: self\n");
        $registry = app(ProjectRegistry::class);

        foreach (['orphan' => 'Unknown `parent`', 'grandchild' => 'itself a sub-project', 'self' => 'its own `parent`'] as $slug => $problem) {
            $p = $registry->find($slug);
            $this->assertNull($p->parent, $slug);
            $this->assertStringContainsString($problem, implode(' ', $p->problems), $slug);
            $this->assertTrue($registry->topLevel()->contains('slug', $slug), $slug);
        }
    }

    public function test_archiving_the_parent_hides_its_sub_projects(): void
    {
        $this->write('hunt', "name: Hunt\nstatus: archived\npath: {$this->tmp}/hunt\n");
        $registry = app(ProjectRegistry::class);

        $this->assertFalse($registry->visible()->contains('slug', 'hunt-city'));
        $this->assertTrue($registry->children('hunt')->contains('slug', 'hunt-city'));
    }

    public function test_pages_show_sub_projects_and_the_way_back(): void
    {
        $this->get('/')->assertOk()->assertSee('Hunt')->assertSee(route('project', 'hunt-city'), false);
        $this->get('/p/hunt')->assertOk()->assertSee('Sub-projects')->assertSee('City');
        $this->get('/p/hunt-city')->assertOk()->assertSee(route('project', 'hunt'), false)->assertSee('Sub-project');
    }

    private function write(string $slug, string $yaml): void
    {
        file_put_contents("{$this->tmp}/registry/{$slug}.yml", $yaml);
        app(ProjectRegistry::class)->forget();
    }
}
