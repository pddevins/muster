<?php

namespace App\Livewire;

use App\Muster\Project;
use App\Muster\ProjectRegistry;
use App\Muster\ProjectStatus;
use Livewire\Component;
use Throwable;

class ProjectPage extends Component
{
    public string $slug;

    /** Result of the last archive/unarchive: ['ok' => bool, 'message' => string]. */
    public ?array $flash = null;

    public function mount(string $slug, ProjectRegistry $registry): void
    {
        abort_unless($registry->find($slug), 404);
        $this->slug = $slug;
        $this->flash = session('project-flash');
    }

    public function archive(ProjectRegistry $registry, ProjectStatus $status): void
    {
        $this->change(fn (Project $p) => $status->archive($p), $registry);
    }

    public function unarchive(ProjectRegistry $registry, ProjectStatus $status): void
    {
        $this->change(fn (Project $p) => $status->unarchive($p), $registry);
    }

    public function render(ProjectRegistry $registry)
    {
        /** @var Project $project */
        $project = $registry->find($this->slug) ?? abort(404);

        $parent = $project->parent ? $registry->find($project->parent) : null;

        return view('livewire.project-page', [
            'project' => $project,
            'parent' => $parent,
            'children' => $registry->children($project->slug),
            'cardWidgets' => fn (Project $p) => app(\App\Muster\SourceFactory::class)->cardWidgets($p),
        ])->title($parent ? $project->name.' · '.$parent->name : $project->name);
    }

    private function change(callable $do, ProjectRegistry $registry): void
    {
        try {
            $message = $do($registry->find($this->slug) ?? abort(404));
        } catch (Throwable $e) {
            $this->flash = ['ok' => false, 'message' => $e->getMessage()];

            return;
        }
        // Reload the page so the sidebar and overview pick up the new status.
        session()->flash('project-flash', ['ok' => true, 'message' => $message]);
        $this->redirect(route('project', $this->slug), navigate: true);
    }
}
