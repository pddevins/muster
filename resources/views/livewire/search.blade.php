<div x-data="{
        open: false,
        active: 0,
        show() { this.open = true; this.$nextTick(() => { this.$refs.q.focus(); this.$refs.q.select(); }) },
        links() { return [...this.$refs.results.querySelectorAll('a[data-result]')] },
        move(step) {
            const l = this.links(); if (! l.length) return;
            this.active = (this.active + step + l.length) % l.length;
            l[this.active].scrollIntoView({ block: 'nearest' });
        },
        go() { const a = this.links()[this.active]; if (a) { this.open = false; a.click(); } },
     }"
     x-on:keydown.ctrl.k.window.prevent="open ? open = false : show()"
     x-on:keydown.meta.k.window.prevent="open ? open = false : show()"
     x-on:keydown.slash.window="if (! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable) { $event.preventDefault(); show() }"
     x-on:open-search.window="show()"
     x-on:keydown.escape.window="open = false"
     x-effect="links().forEach((a, i) => a.classList.toggle('bg-raised', i === active))">
    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 bg-black/70 px-4" x-on:click.self="open = false" role="dialog" aria-modal="true" aria-label="Search">
        <div class="mx-auto mt-[10vh] max-w-2xl overflow-hidden rounded-xl border border-line bg-surface shadow-2xl">
            <div class="flex items-center gap-3 border-b border-line px-4">
                <svg class="size-4 text-ink-2 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z"/></svg>
                <input x-ref="q" type="search" wire:model.live.debounce.200ms="q" autocomplete="off" spellcheck="false"
                       placeholder="Search projects and every project's markdown"
                       x-on:input="active = 0"
                       x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)" x-on:keydown.enter.prevent="go()"
                       class="h-12 flex-1 bg-transparent outline-none placeholder:text-ink-3">
                <span wire:loading class="text-xs text-ink-3">searching…</span>
                <kbd class="rounded border border-line px-1.5 text-[11px] text-ink-3">Esc</kbd>
            </div>
            <div x-ref="results" class="max-h-[60vh] overflow-y-auto p-2">
                @if (mb_strlen(trim($q)) < 2)
                    <p class="px-2 py-6 text-center text-ink-3">Type at least 2 characters. ↑ ↓ to move, Enter to open.</p>
                @elseif (! $results['projects'] && ! $results['files'])
                    <p class="px-2 py-6 text-center text-ink-3">Nothing matches “{{ $q }}”.</p>
                @else
                    @foreach ($results['projects'] as $p)
                        <a data-result href="{{ route('project', $p['slug']) }}" wire:navigate wire:key="p-{{ $p['slug'] }}"
                           class="flex items-center gap-2 rounded-md px-3 py-2 hover:bg-raised">
                            <span class="size-2 rounded-full" style="background: {{ $p['color'] }}"></span>
                            <span class="font-medium">{{ $p['name'] }}</span><span class="text-xs text-ink-3">project · {{ $p['group'] }}</span>
                        </a>
                    @endforeach
                    @foreach ($results['files'] as $f)
                        <a data-result href="{{ $f['url'] }}" wire:key="f-{{ md5($f['path']) }}" class="block rounded-md px-3 py-2 hover:bg-raised">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="size-2 shrink-0 rounded-full" style="background: {{ $f['project']['color'] }}"></span>
                                <span class="font-medium truncate">{{ $f['title'] }}</span>
                                <span class="ml-auto shrink-0 text-xs text-ink-3">{{ \Carbon\Carbon::createFromTimestamp($f['mtime'])->diffForHumans(short: true) }}</span>
                            </div>
                            <div class="pl-4 font-mono text-[11px] text-ink-3 truncate">{{ $f['project']['name'] }} / {{ $f['relative'] }}</div>
                            @foreach ($f['snippets'] as $s)
                                <div class="pl-4 text-xs text-ink-2 truncate [&_mark]:bg-s4/40 [&_mark]:text-ink [&_mark]:rounded-sm">{!! $s['html'] !!}</div>
                            @endforeach
                        </a>
                    @endforeach
                    @if ($results['truncated'])<p class="px-3 py-2 text-xs text-ink-3">Showing the top {{ count($results['files']) }}. Add a word to narrow it down.</p>@endif
                @endif
            </div>
        </div>
    </div>
</div>
