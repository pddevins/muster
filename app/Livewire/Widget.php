<?php

namespace App\Livewire;

use App\Muster\Project;
use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use App\Muster\Sources\Actionable;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * One widget, loaded after the page so a slow source (Google, a LAN service
 * that's down) never holds up the rest. Polls to stay current.
 */
#[Lazy]
class Widget extends Component
{
    public string $slug;

    public int $index;

    /** "card" on the overview, "full" on a project page. */
    public string $mode = 'full';

    /** Set for widgets that aren't tied to a registry file (the overview calendar). */
    public array $inline = [];

    /** Result of the last button press: ['ok' => bool, 'message' => string]. */
    public ?array $flash = null;

    /**
     * This viewer's view state for sources that have one (the triage widget's search,
     * filter and sort). Untrusted: each source normalizes it before use.
     */
    public array $ui = [];

    public function placeholder()
    {
        return view('livewire.widget-placeholder', ['mode' => $this->mode]);
    }

    /** Another widget changed project data; re-render with fresh reads. */
    #[On('project-data-changed')]
    public function reload(): void {}

    public function act(string $action, array $payload = []): void
    {
        [$project, $widget] = $this->resolve();
        $source = $widget ? app(SourceFactory::class)->make($widget['type']) : null;

        if (! $source instanceof Actionable || $this->mode !== 'full') {
            $this->flash = ['ok' => false, 'message' => 'This widget has no actions.'];

            return;
        }

        try {
            $options = app(SourceFactory::class)->options($project, $widget);
            // An action that returns '' is quiet: its widget shows the change itself.
            $message = $source->act($project, $options, $action, $payload);
            $this->flash = $message === '' ? null : ['ok' => true, 'message' => $message];
            $this->dispatch('project-data-changed');
        } catch (Throwable $e) {
            $this->flash = ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function render(SourceFactory $sources)
    {
        [$project, $widget] = $this->resolve();
        $result = $widget ? $sources->run($project, $widget) : ['type' => 'missing', 'title' => 'Missing widget', 'options' => [], 'data' => null, 'error' => 'This widget no longer exists in the registry.'];

        return view('livewire.widget', ['w' => $result, 'project' => $project, 'mode' => $this->mode]);
    }

    /** @return array{0: ?Project, 1: ?array} */
    private function resolve(): array
    {
        $project = $this->inline
            ? new Project('_home', 'Home', 'Home', '#338ced', 0, 'active', null, null, [], [$this->inline], '')
            : app(ProjectRegistry::class)->find($this->slug);

        return [$project, $project?->widgets[$this->index] ?? null];
    }
}
