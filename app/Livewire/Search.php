<?php

namespace App\Livewire;

use App\Muster\Search as SearchIndex;
use Livewire\Component;

class Search extends Component
{
    public string $q = '';

    public function render(SearchIndex $search)
    {
        return view('livewire.search', ['results' => $search->run($this->q)]);
    }
}
