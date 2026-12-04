{{--
    Agent files and agent-only folders render with .agent-item, which the widget frame hides
    until "Show all" (sources/docs-header.blade.php). Counts come in both forms for the same reason.
--}}
@php
    $docLink = fn ($file) => $file['link'] !== null ? route('doc', ['slug' => $project->slug, 'f' => $file['link']]) : null;
    $folders = collect($data['groups'])->where('folder', '!=', '')->where('agent', false)->count();
@endphp
@if ($mode === 'card')
    <div class="text-xs text-ink-2">{{ $data['count'] }} {{ \Illuminate\Support\Str::plural('doc', $data['count']) }} in {{ $folders }} {{ \Illuminate\Support\Str::plural('folder', $folders) }}</div>
    @if ($data['newest'])
        <div class="mt-1 text-xs text-ink-3">Last changed</div>
        @php $n = $data['newest']; $href = $docLink($n); @endphp
        <div class="flex justify-between gap-3">
            @if ($href)
                <a href="{{ $href }}" class="truncate hover:underline">{{ $n['title'] ?? $n['path'] }}</a>
            @else
                <span class="truncate">{{ $n['title'] ?? $n['path'] }}</span>
            @endif
            <span class="text-xs text-ink-3 shrink-0">{{ \Carbon\Carbon::createFromTimestamp($n['mtime'])->diffForHumans(short: true) }}</span>
        </div>
    @endif
@else
    @if (! $data['count'])
        <p class="text-ink-2">No markdown files here{{ $data['hidden'] ? ' besides agent instructions' : '' }}.</p>
    @endif
    <div class="grid gap-x-6 gap-y-2 md:grid-cols-2">
        @foreach ($data['groups'] as $g)
            @php $shown = collect($g['files'])->where('agent', false)->count(); @endphp
            <details open @class(['min-w-0 group', 'agent-item' => $g['agent']])>
                <summary class="flex cursor-pointer list-none items-baseline gap-2 rounded py-1.5 hover:text-ink focus-visible:outline focus-visible:outline-2">
                    <span aria-hidden="true" class="text-ink-3 text-xs transition-transform group-open:rotate-90">▸</span>
                    <span class="font-medium {{ $g['folder'] === '' ? '' : 'font-mono text-sm' }}">{{ $g['folder'] === '' ? 'Top level' : $g['folder'] }}</span>
                    @if ($g['agent'])
                        <span class="text-xs text-ink-3">agent</span>
                    @endif
                    @if ($shown === count($g['files']))
                        <span class="text-xs text-ink-3 tabular-nums">{{ $shown }}</span>
                    @else
                        <span class="count-visible text-xs text-ink-3 tabular-nums">{{ $shown }}</span>
                        <span class="count-all text-xs text-ink-3 tabular-nums">{{ count($g['files']) }}</span>
                    @endif
                </summary>
                <ul class="mb-2 ml-4 border-l border-line pl-3">
                    @foreach ($g['files'] as $f)
                        @php $href = $docLink($f); @endphp
                        <li @class(['flex items-baseline justify-between gap-3 py-0.5', 'agent-item' => $f['agent']])>
                            <span class="min-w-0 truncate">
                                @if ($href)
                                    <a href="{{ $href }}" class="hover:underline">{{ $f['title'] ?? $f['path'] }}</a>
                                @else
                                    {{ $f['title'] ?? $f['path'] }}
                                @endif
                                @if ($f['title'])
                                    <span class="ml-1 font-mono text-xs text-ink-3">{{ $f['path'] }}</span>
                                @endif
                                @if ($f['agent'] && ! $g['agent'])
                                    <span class="ml-1 text-xs text-ink-3">agent</span>
                                @endif
                            </span>
                            <span class="text-xs text-ink-3 shrink-0">{{ \Carbon\Carbon::createFromTimestamp($f['mtime'])->diffForHumans(short: true) }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
    @if ($data['truncated'])
        <p class="mt-2 text-xs text-warning">⚠ Showing the first files only. Narrow it with <code>path:</code>, <code>exclude:</code> or <code>depth:</code>.</p>
    @endif
@endif
