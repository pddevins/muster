<div wire:poll.{{ $mode === 'card' ? '120' : '60' }}s.visible
     @class(['rounded-xl bg-surface border border-line', 'p-4' => $mode === 'full', 'p-0' => $mode === 'card'])>
    @if ($mode === 'full')
        <h3 class="text-xs uppercase tracking-wider text-ink-2 mb-3">{{ $w['title'] }}</h3>
    @endif
    @if ($flash)
        <div wire:key="flash-{{ md5($flash['message']) }}" @class(['mb-3 flex items-start gap-2 rounded-md border px-3 py-2',
            'border-good/40 bg-good/10 text-good-text' => $flash['ok'], 'border-critical/40 bg-critical/10 text-critical-text' => ! $flash['ok']])>
            <span aria-hidden="true">{{ $flash['ok'] ? '✓' : '⚠' }}</span><span class="flex-1">{{ $flash['message'] }}</span>
            <button type="button" wire:click="$set('flash', null)" class="text-ink-2 hover:text-ink" aria-label="Dismiss">×</button>
        </div>
    @endif
    @if ($w['error'])
        <div class="flex gap-2 rounded-md border border-critical/40 bg-critical/10 px-3 py-2 text-critical-text {{ $mode === 'card' ? 'm-3' : '' }}">
            <span aria-hidden="true">⚠</span><span><span class="font-medium">Couldn't load.</span> {{ $w['error'] }}</span>
        </div>
    @else
        <div @class(['p-4' => $mode === 'card'])>
            @include('sources.'.$w['type'], ['data' => $w['data'], 'options' => $w['options'], 'project' => $project, 'mode' => $mode])
        </div>
    @endif
</div>
