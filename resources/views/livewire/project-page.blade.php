<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-[11px] uppercase tracking-wider text-ink-3">
                <span class="size-2 rounded-full" style="background: {{ $project->color }}"></span>
                @if ($parent)
                    <a href="{{ route('project', $parent->slug) }}" wire:navigate class="hover:text-ink hover:underline underline-offset-2">{{ $parent->name }}</a>
                    <span aria-hidden="true">/</span><span>Sub-project</span>
                @else
                    {{ $project->group }}
                @endif
                @if ($project->status !== 'active')<span class="rounded bg-raised px-1.5 normal-case tracking-normal">{{ $project->status }}</span>@endif
            </div>
            <h1 class="text-2xl font-semibold tracking-tight mt-1">{{ $project->name }}</h1>
            @if ($project->description)<p class="text-ink-2 mt-1 max-w-3xl">{{ $project->description }}</p>@endif
            @if ($project->path)
                <p class="mt-2 font-mono text-xs text-ink-3 select-all">{{ preg_replace('#^'.preg_quote(\App\Muster\ProjectRegistry::home(), '#').'(?=/|$)#', '~', $project->path) }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($project->links as $link)
                <a href="{{ $link['url'] }}" target="_blank" rel="noopener" class="rounded-md border border-line bg-surface px-3 py-1.5 hover:border-axis">{{ $link['label'] }} ↗</a>
            @endforeach
            @if ($project->status === 'archived')
                <button type="button" wire:click="unarchive" wire:loading.attr="disabled" class="rounded-md border border-line bg-surface px-3 py-1.5 hover:border-axis">Unarchive</button>
            @else
                <button type="button" wire:click="archive" wire:loading.attr="disabled"
                        wire:confirm="Archive {{ $project->name }}? It leaves the overview, sidebar and search, and its alerts, overdue items and digest lines stop until you unarchive it. Nothing is deleted."
                        class="rounded-md border border-line bg-surface px-3 py-1.5 text-ink-2 hover:text-ink hover:border-axis">Archive</button>
            @endif
        </div>
    </div>

    @if ($flash)
        <div wire:key="flash-{{ md5($flash['message']) }}" @class(['mb-6 flex items-start gap-2 rounded-md border px-4 py-3',
            'border-good/40 bg-good/10 text-good-text' => $flash['ok'], 'border-critical/40 bg-critical/10 text-critical-text' => ! $flash['ok']])>
            <span aria-hidden="true">{{ $flash['ok'] ? '✓' : '⚠' }}</span><span class="flex-1">{{ $flash['message'] }}</span>
            <button type="button" wire:click="$set('flash', null)" class="text-ink-2 hover:text-ink" aria-label="Dismiss">×</button>
        </div>
    @endif

    @if ($project->status === 'archived')
        <div class="mb-6 rounded-md border border-line bg-surface px-4 py-3 text-ink-2">
            <span class="font-medium text-ink">Archived.</span> Hidden from the overview, sidebar and search, and left out of alerts and the digest. Widgets below still work. Unarchive to bring it back.
        </div>
    @endif

    @if ($project->problems)
        <div class="mb-6 rounded-md border border-warning/40 bg-warning/10 px-4 py-3 text-warning">
            <div class="font-medium">Registry problems in {{ basename($project->file) }}</div>
            <ul class="list-disc pl-5 mt-1">@foreach ($project->problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($children->isNotEmpty())
        <section class="mb-6">
            <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-2">Sub-projects</h2>
            <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                @foreach ($children as $child)
                    <article wire:key="child-{{ $child->slug }}" class="min-w-0 rounded-xl border border-line bg-page overflow-hidden flex flex-col" style="border-top: 3px solid {{ $child->color }}">
                        <a href="{{ route('project', $child->slug) }}" wire:navigate class="flex items-start justify-between gap-3 px-4 pt-3 pb-2 group">
                            <div class="min-w-0">
                                <div class="font-semibold text-base group-hover:underline underline-offset-2 truncate">{{ $child->name }}</div>
                                @if ($child->description)<div class="text-ink-2 text-xs mt-0.5 line-clamp-2">{{ $child->description }}</div>@endif
                            </div>
                            <span class="text-ink-3 group-hover:text-ink mt-1" aria-hidden="true">→</span>
                        </a>
                        <div class="px-2 pb-2 space-y-2 flex-1">
                            @foreach ($cardWidgets($child) as $i)
                                <livewire:widget :slug="$child->slug" :index="$i" mode="card" :key="$child->slug.'-card-'.$i" />
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid gap-4 xl:grid-cols-2">
        @forelse ($project->widgets as $i => $widget)
            <div @class(['min-w-0', 'xl:col-span-2' => ! empty($widget['wide'])])>
                <livewire:widget :slug="$project->slug" :index="$i" mode="full" :key="$project->slug.'-full-'.$i" />
            </div>
        @empty
            <p class="text-ink-2">No widgets configured. Add a <code>widgets:</code> list to {{ basename($project->file) }}.</p>
        @endforelse
    </div>
</div>
