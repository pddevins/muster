<div>
    <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ now(config('muster.timezone'))->format('l, F j') }}</h1>
            <p class="text-ink-2 mt-1">{{ $cards->count() }} projects. Widgets refresh on their own every couple of minutes.</p>
        </div>
    </div>

    @if ($flash)
        <div wire:key="flash-{{ md5($flash['message']) }}" @class(['mb-6 flex items-start gap-2 rounded-md border px-4 py-3 max-w-3xl',
            'border-good/40 bg-good/10 text-good-text' => $flash['ok'], 'border-critical/40 bg-critical/10 text-critical-text' => ! $flash['ok']])>
            <span aria-hidden="true">{{ $flash['ok'] ? '✓' : '⚠' }}</span><span class="flex-1">{{ $flash['message'] }}</span>
            <button type="button" wire:click="$set('flash', null)" class="text-ink-2 hover:text-ink" aria-label="Dismiss">×</button>
        </div>
    @endif

    @if (\App\Plugins\Plugins::on('google'))
    <section class="mb-8">
        <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-2">Coming up</h2>
        <livewire:widget slug="_home" :index="0" mode="card" :inline="['type' => 'calendar', 'days' => 7, 'compact_days' => 3, 'shipments' => true]" :key="'home-calendar'" />
    </section>
    @endif

    @if ($cards->isEmpty())
        <section class="rounded-xl bg-surface border border-line p-6 max-w-2xl">
            <h2 class="font-medium">No projects yet</h2>
            <p class="mt-2 text-ink-2">Add one YAML file per project to <code class="font-mono text-xs">{{ config('muster.registry') }}</code>. Start from <code class="font-mono text-xs">examples/projects/</code> (the demo works as is) or <code class="font-mono text-xs">projects/_TEMPLATE.yml.example</code>, then run <code class="font-mono text-xs">php artisan muster:check</code>. New files show up on the next page load.</p>
        </section>
    @endif

    <section>
        <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-2">Projects</h2>
        <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
            @foreach ($cards as $card)
                @php $p = $card['project']; @endphp
                <article class="min-w-0 rounded-xl border border-line bg-page overflow-hidden flex flex-col" style="border-top: 3px solid {{ $p->color }}">
                    <a href="{{ route('project', $p->slug) }}" wire:navigate class="flex items-start justify-between gap-3 px-4 pt-3 pb-2 group">
                        <div class="min-w-0">
                            <div class="text-[11px] uppercase tracking-wider text-ink-3">{{ $p->group }}</div>
                            <div class="font-semibold text-base group-hover:underline underline-offset-2 truncate">{{ $p->name }}</div>
                            @if ($p->description)<div class="text-ink-2 text-xs mt-0.5 line-clamp-2">{{ $p->description }}</div>@endif
                        </div>
                        <span class="text-ink-3 group-hover:text-ink mt-4" aria-hidden="true">→</span>
                    </a>
                    @if ($card['children']->isNotEmpty())
                        <div class="px-4 pb-2 flex flex-wrap gap-1.5" aria-label="Sub-projects">
                            @foreach ($card['children'] as $child)
                                <a href="{{ route('project', $child->slug) }}" wire:navigate
                                   class="rounded-md border border-line bg-surface px-2 py-0.5 text-xs text-ink-2 hover:text-ink hover:border-axis">{{ $child->name }}</a>
                            @endforeach
                        </div>
                    @endif
                    <div class="px-2 pb-2 space-y-2 flex-1">
                        @forelse ($card['widgets'] as $i)
                            <livewire:widget :slug="$p->slug" :index="$i" mode="card" :key="$p->slug.'-card-'.$i" />
                        @empty
                            <p class="px-2 py-3 text-ink-3">No widgets yet. Add some in {{ basename($p->file) }}.</p>
                        @endforelse
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @if ($archived->isNotEmpty())
        <details class="mt-8 group">
            <summary class="cursor-pointer select-none text-xs uppercase tracking-wider text-ink-2 hover:text-ink">Archived ({{ $archived->count() }})</summary>
            <p class="mt-2 text-ink-3 text-xs max-w-3xl">Off the sidebar and search, and left out of alerts and the digest. Nothing is deleted.</p>
            <ul class="mt-3 divide-y divide-line rounded-xl border border-line bg-page max-w-3xl">
                @foreach ($archived as $p)
                    <li class="flex items-center gap-3 px-4 py-2.5" wire:key="archived-{{ $p->slug }}">
                        <span class="size-2 rounded-full shrink-0" style="background: {{ $p->color }}"></span>
                        <a href="{{ route('project', $p->slug) }}" wire:navigate class="min-w-0 flex-1 hover:underline underline-offset-2">
                            <span class="font-medium">{{ $p->name }}</span>
                            <span class="text-ink-3 text-xs ml-1">{{ $p->group }}</span>
                        </a>
                        <button type="button" wire:click="unarchive('{{ $p->slug }}')" wire:loading.attr="disabled"
                                class="rounded-md border border-line bg-surface px-2.5 py-1 text-xs hover:border-axis">Unarchive</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
