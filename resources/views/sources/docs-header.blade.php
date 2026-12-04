{{-- Top-right header action for the docs widget. wire:ignore keeps the label through polls. --}}
@if (($data['hidden'] ?? 0) > 0)
    <button type="button" wire:ignore x-on:click="showAll = ! showAll" x-bind:aria-pressed="showAll"
            x-text="showAll ? 'Hide agent files' : 'Show all'"
            title="{{ $data['hidden'] }} agent instruction {{ \Illuminate\Support\Str::plural('file', $data['hidden']) }}"
            class="text-xs text-ink-2 underline hover:text-ink">Show all</button>
@endif
