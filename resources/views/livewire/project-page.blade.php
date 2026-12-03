<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-[11px] uppercase tracking-wider text-ink-3">
                <span class="size-2 rounded-full" style="background: {{ $project->color }}"></span>{{ $project->group }}
                @if ($project->status !== 'active')<span class="rounded bg-raised px-1.5 normal-case tracking-normal">{{ $project->status }}</span>@endif
            </div>
            <h1 class="text-2xl font-semibold tracking-tight mt-1">{{ $project->name }}</h1>
            @if ($project->description)<p class="text-ink-2 mt-1 max-w-3xl">{{ $project->description }}</p>@endif
            @if ($project->path)
                <p class="mt-2 font-mono text-xs text-ink-3 select-all">{{ preg_replace('#^'.preg_quote(\App\Muster\ProjectRegistry::home(), '#').'(?=/|$)#', '~', $project->path) }}</p>
            @endif
        </div>
        @if ($project->links)
            <div class="flex flex-wrap gap-2">
                @foreach ($project->links as $link)
                    <a href="{{ $link['url'] }}" target="_blank" rel="noopener" class="rounded-md border border-line bg-surface px-3 py-1.5 hover:border-axis">{{ $link['label'] }} ↗</a>
                @endforeach
            </div>
        @endif
    </div>

    @if ($project->problems)
        <div class="mb-6 rounded-md border border-warning/40 bg-warning/10 px-4 py-3 text-warning">
            <div class="font-medium">Registry problems in {{ basename($project->file) }}</div>
            <ul class="list-disc pl-5 mt-1">@foreach ($project->problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </div>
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
