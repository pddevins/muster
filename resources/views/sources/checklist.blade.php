@php $color = $project->color; @endphp
<div class="flex items-center gap-4">
    <x-ring :percent="$data['percent']" :color="$color" :size="$mode === 'card' ? 56 : 84" />
    <div class="min-w-0">
        <div class="text-ink-2 text-xs">{{ $data['done'] }} of {{ $data['total'] }} done
            @if ($data['overdue'])<span class="ml-1 text-critical-text">· ⚠ {{ $data['overdue'] }} past target</span>@endif
        </div>
        @if ($data['next'])
            <div class="mt-1 text-xs text-ink-3">Next up</div>
            <div class="font-medium {{ $mode === 'card' ? 'line-clamp-2' : '' }}">{{ $data['next']['title'] }}</div>
            @if ($data['next']['due'])
                <div class="text-xs {{ $data['next']['overdue'] ? 'text-critical-text' : 'text-ink-2' }}">Target {{ \Carbon\Carbon::parse($data['next']['due'])->format('D M j') }}@if ($data['next']['overdue']) (past)@endif</div>
            @endif
        @else
            <div class="mt-1 font-medium text-good-text">✓ All done</div>
        @endif
    </div>
</div>

@if ($mode === 'full')
    <div class="mt-5 space-y-3">
        @foreach ($data['sections'] as $section)
            <details @if (! $section['folded']) open @endif class="rounded-lg bg-raised/40 px-3 py-2">
                <summary class="cursor-pointer select-none flex items-center gap-3">
                    <span class="font-medium flex-1 truncate">{{ $section['name'] }}</span>
                    @if ($data['multi'] && $section['status'])
                        <span class="text-[11px] uppercase tracking-wide {{ $section['status'] === 'active' ? 'text-ink' : 'text-ink-3' }}">{{ $section['status'] }}</span>
                    @endif
                    <span class="text-xs text-ink-2 tabular-nums">{{ $section['done'] }}/{{ $section['total'] }}</span>
                    <span class="w-20"><x-meter :percent="$section['total'] ? $section['done'] / $section['total'] * 100 : 0" :color="$color" :height="4" /></span>
                </summary>
                <ul class="mt-2 space-y-1.5">
                    @foreach ($section['items'] as $item)
                        <li wire:key="item-{{ $item['line'] }}-{{ $item['hash'] }}"
                            x-data="{ open: false, date: '{{ $data['today'] }}', note: '' }"
                            style="padding-left: {{ $item['indent'] * 1.25 }}rem">
                            <div class="flex gap-2 {{ $item['done'] ? 'text-ink-3' : '' }}">
                                @if ($data['editable'])
                                    <button type="button"
                                            @if ($item['done'])
                                                wire:click="act('toggle', { line: {{ $item['line'] }}, hash: '{{ $item['hash'] }}', file: @js($item['file']), done: false })"
                                                wire:confirm="Reopen “{{ $item['title'] }}”?&#10;&#10;This unticks it and removes its done date{{ $item['note'] ? ' and note' : '' }} from {{ basename($item['file']) }}."
                                                aria-label="Reopen {{ $item['title'] }}"
                                            @else
                                                x-on:click="open = ! open; $nextTick(() => open && $refs.note.focus())"
                                                aria-label="Mark {{ $item['title'] }} done"
                                            @endif
                                            wire:loading.attr="disabled"
                                            class="shrink-0 mt-0.5 size-4 rounded border grid place-items-center text-[10px] cursor-pointer transition-colors
                                                   {{ $item['done'] ? 'border-good/50 text-good-text hover:border-critical/60 hover:text-critical-text' : 'border-axis hover:border-good hover:bg-good/15' }}"
                                            title="{{ $item['done'] ? 'Reopen' : 'Mark done' }}">{{ $item['done'] ? '✓' : '' }}</button>
                                @else
                                    <span class="shrink-0 mt-0.5 size-4 rounded border grid place-items-center text-[10px] {{ $item['done'] ? 'border-good/50 text-good-text' : 'border-axis' }}">{{ $item['done'] ? '✓' : '' }}</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="{{ $item['done'] ? 'line-through' : 'font-medium' }}">{{ $item['title'] }}</span>
                                    @if ($item['done'] && $item['done_on'])
                                        <span class="ml-1 text-xs text-good-text no-underline">✓ {{ \Carbon\Carbon::parse($item['done_on'])->format('M j') }}@if ($item['note']) · {{ $item['note'] }}@endif</span>
                                    @endif
                                    @if ($item['due'] && ! $item['done'])
                                        <span class="ml-1 text-xs {{ $item['overdue'] ? 'text-critical-text' : 'text-ink-2' }}">{{ $item['overdue'] ? '⚠ ' : '' }}{{ \Carbon\Carbon::parse($item['due'])->format('M j') }}</span>
                                    @endif
                                    @if ($item['detail'])<span class="text-xs {{ $item['done'] ? 'text-ink-3 line-clamp-1' : 'text-ink-2 line-clamp-2' }}">{{ $item['detail'] }}</span>@endif
                                </span>
                            </div>
                            @if ($data['editable'] && ! $item['done'])
                                <form x-show="open" x-cloak x-transition.opacity
                                      x-on:submit.prevent="$wire.act('toggle', { line: {{ $item['line'] }}, hash: '{{ $item['hash'] }}', file: @js($item['file']), done: true, date, note }); open = false"
                                      x-on:keydown.escape.stop="open = false"
                                      class="ml-6 mt-2 flex flex-wrap items-center gap-2 rounded-md border border-line bg-page/60 p-2 text-xs">
                                    <label class="flex items-center gap-1.5 text-ink-2">Done on
                                        <input type="date" x-model="date" max="{{ $data['today'] }}" required
                                               class="rounded border border-line bg-surface px-1.5 py-1 text-ink [color-scheme:dark]">
                                    </label>
                                    <input type="text" x-ref="note" x-model="note" maxlength="120"
                                           placeholder="Note, e.g. confirmation number (optional)"
                                           class="min-w-48 flex-1 rounded border border-line bg-surface px-2 py-1 text-ink placeholder:text-ink-3">
                                    <button type="submit" class="rounded border border-good/50 bg-good/15 px-2.5 py-1 text-ink hover:bg-good/25">Mark done</button>
                                    <button type="button" x-on:click="open = false" class="px-1.5 py-1 text-ink-2 hover:text-ink">Cancel</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($data['multi'] && ! str_starts_with($section['file'], '/'))
                    <a href="{{ route('doc', ['slug' => $project->slug, 'f' => $section['file']]) }}" class="mt-2 inline-block text-xs text-ink-2 underline">Open {{ basename($section['file']) }}</a>
                @endif
            </details>
        @endforeach
    </div>
    @if ($data['file'] && str_starts_with($data['file'], $project->path ?? "\0"))
        <a href="{{ route('doc', ['slug' => $project->slug, 'f' => substr($data['file'], strlen($project->path) + 1)]) }}" class="mt-3 inline-block text-xs text-ink-2 underline">Open {{ basename($data['file']) }}</a>
    @endif
@endif
