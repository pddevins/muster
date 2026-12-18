<?php

namespace App\Livewire;

use App\Muster\ProjectRegistry;
use App\Muster\ProjectStatus;
use App\Muster\SourceFactory;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Overview')]
class Overview extends Component
{
    /** Result of the last unarchive: ['ok' => bool, 'message' => string]. */
    public ?array $flash = null;

    public function unarchive(string $slug, ProjectRegistry $registry, ProjectStatus $status): void
    {
        $project = $registry->archived()->firstWhere('slug', $slug);
        if (! $project) {
            $this->flash = ['ok' => false, 'message' => 'That project isn\'t archived any more. Reload the page.'];

            return;
        }
        try {
            $message = $status->unarchive($project);
        } catch (Throwable $e) {
            $this->flash = ['ok' => false, 'message' => $e->getMessage()];

            return;
        }
        // Reload so the sidebar picks the project back up.
        session()->flash('overview-flash', ['ok' => true, 'message' => $message]);
        $this->redirect(route('home'), navigate: true);
    }

    public function mount(): void
    {
        $this->flash = session('overview-flash');
    }

    public function render(ProjectRegistry $registry, SourceFactory $sources)
    {
        // Sub-projects are reached through their parent's card and page.
        $cards = $registry->topLevel()->map(fn ($p) => [
            'project' => $p,
            'widgets' => $sources->cardWidgets($p),
            'children' => $registry->children($p->slug),
        ]);

        return view('livewire.overview', ['cards' => $cards, 'archived' => $registry->archived()]);
    }
}
