{{--
    Full-mode widgets taller than the fold start collapsed at the same height everywhere,
    with the content fading out behind an Expand link. Elements whose attributes Alpine
    drives carry wire:ignore.self, so the 60 s poll's morph keeps the viewer's choice.
    `fold: false` in a widget's YAML shows it at full height, with no Expand.
--}}
@php $fold = $mode === 'full' && ($w['options']['fold'] ?? true) !== false; @endphp
<div wire:poll.{{ $mode === 'card' ? '120' : '60' }}s.visible
     @class(['rounded-xl bg-surface border border-line', 'p-4' => $mode === 'full', 'p-0' => $mode === 'card'])
     @if ($fold)
         x-data="{
             collapsed: true,
             overflows: false,
             showAll: false,
             foldRem: 24,
             foldPx() { return this.foldRem * parseFloat(getComputedStyle(document.documentElement).fontSize) },
             inner() { return this.$root.querySelector('[data-fold-inner]') },
             measure() { const el = this.inner(); this.overflows = !! el && el.offsetHeight > this.foldPx() + 48 },
             init() { this.$nextTick(() => { this.measure(); new ResizeObserver(() => this.measure()).observe(this.inner()) }) },
             expand() { this.collapsed = false },
             collapse() {
                 this.collapsed = true;
                 this.$nextTick(() => { if (this.$root.getBoundingClientRect().top < 0) this.$root.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }) });
             },
         }"
     @endif>
    @if ($mode === 'full')
        <div class="mb-3 flex items-center gap-3">
            <h3 class="text-xs uppercase tracking-wider text-ink-2">{{ $w['title'] }}</h3>
            <div class="ml-auto flex items-center gap-4">
                {{-- A type can add its own header actions in sources/<type>-header.blade.php. --}}
                @if (! $w['error'])
                    @includeIf('sources.'.$w['type'].'-header', ['data' => $w['data'], 'options' => $w['options'], 'project' => $project])
                @endif
                @if ($fold)
                    <button type="button" x-show="overflows && ! collapsed" x-cloak wire:ignore.self x-on:click="collapse()"
                            class="text-xs text-ink-2 underline hover:text-ink">Collapse ▴</button>
                @endif
            </div>
        </div>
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
    @elseif ($mode === 'full' && ! $fold)
        @include('sources.'.$w['type'], ['data' => $w['data'], 'options' => $w['options'], 'project' => $project, 'mode' => $mode, 'ui' => $ui])
    @elseif ($mode === 'full')
        <div class="relative">
            {{-- Clipped server-side too, so a long widget never flashes open before Alpine runs.
                 Focus landing inside (a click or Tab into a clipped item) expands it. --}}
            {{-- hide-agent hides .agent-item rows until a header action sets showAll (see app.css). --}}
            <div wire:ignore.self class="fold-body hide-agent" x-bind:class="{ 'hide-agent': ! showAll }" style="max-height: 24rem; overflow: hidden"
                 x-bind:style="collapsed && overflows ? 'max-height: ' + foldPx() + 'px; overflow: hidden' : ''"
                 x-on:focusin="if (collapsed && overflows) expand()">
                <div data-fold-inner class="flow-root">
                    @include('sources.'.$w['type'], ['data' => $w['data'], 'options' => $w['options'], 'project' => $project, 'mode' => $mode, 'ui' => $ui])
                </div>
            </div>
            <div x-show="collapsed && overflows" x-cloak wire:ignore.self
                 class="pointer-events-none absolute inset-x-0 bottom-0 flex h-28 items-end justify-center bg-linear-to-b from-surface/0 via-surface/85 to-surface">
                <button type="button" x-on:click="expand()"
                        class="pointer-events-auto rounded px-2 py-1 text-xs text-ink-2 underline hover:text-ink">Expand ▾</button>
            </div>
        </div>
        <div x-show="overflows && ! collapsed" x-cloak wire:ignore.self class="mt-3 flex justify-center">
            <button type="button" x-on:click="collapse()"
                    class="rounded px-2 py-1 text-xs text-ink-2 underline hover:text-ink">Collapse ▴</button>
        </div>
    @else
        <div class="p-4">
            @include('sources.'.$w['type'], ['data' => $w['data'], 'options' => $w['options'], 'project' => $project, 'mode' => $mode, 'ui' => $ui])
        </div>
    @endif
</div>
