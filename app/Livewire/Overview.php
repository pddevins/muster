<?php

namespace App\Livewire;

use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Overview')]
class Overview extends Component
{
    public function render(ProjectRegistry $registry, SourceFactory $sources)
    {
        $cards = $registry->visible()->map(fn ($p) => [
            'project' => $p,
            'widgets' => $sources->cardWidgets($p),
        ]);

        return view('livewire.overview', ['cards' => $cards]);
    }
}
