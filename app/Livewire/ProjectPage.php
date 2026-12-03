<?php

namespace App\Livewire;

use App\Muster\Project;
use App\Muster\ProjectRegistry;
use Livewire\Component;

class ProjectPage extends Component
{
    public string $slug;

    public function mount(string $slug, ProjectRegistry $registry): void
    {
        abort_unless($registry->find($slug), 404);
        $this->slug = $slug;
    }

    public function render(ProjectRegistry $registry)
    {
        /** @var Project $project */
        $project = $registry->find($this->slug) ?? abort(404);

        return view('livewire.project-page', ['project' => $project])->title($project->name);
    }
}
