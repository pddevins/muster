<div>
    <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ now(config('muster.timezone'))->format('l, F j') }}</h1>
            <p class="text-ink-2 mt-1">{{ $cards->count() }} projects. Widgets refresh on their own every couple of minutes.</p>
        </div>
    </div>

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
</div>
