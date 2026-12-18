{{-- Pinned files side by side. Big images show a cached preview and open full size on click. --}}
@php
    $fileUrl = fn ($item, $preview = false) => $item['link'] !== null
        ? route('file', array_filter(['slug' => $project->slug, 'f' => $item['link'], 'preview' => $preview ? 1 : null, 'v' => $item['mtime']]))
        : null;
    $cols = min(count($data['items']), 3);
@endphp
@if ($mode === 'card')
    @php $images = collect($data['items'])->where('kind', 'image'); $texts = collect($data['items'])->where('kind', '!=', 'image'); @endphp
    @if ($images->isNotEmpty())
        <div class="flex gap-2">
            @foreach ($images as $item)
                @if ($fileUrl($item))
                    <img src="{{ $fileUrl($item, true) }}" alt="{{ $item['name'] }}" loading="lazy" class="h-40 min-w-0 flex-1 rounded-md border border-line object-cover">
                @endif
            @endforeach
        </div>
    @endif
    @if ($texts->isNotEmpty())
        <div class="mt-2 text-xs text-ink-2 truncate">{{ $texts->pluck('name')->join(' · ') }}</div>
    @endif
@else
    <div @class(['grid gap-6 items-start', 'lg:grid-cols-2' => $cols === 2, 'lg:grid-cols-3' => $cols >= 3])>
        @foreach ($data['items'] as $item)
            <figure class="min-w-0" wire:key="pinned-{{ md5($item['name']) }}">
                @if ($item['kind'] === 'image')
                    @if ($fileUrl($item))
                        <a href="{{ $fileUrl($item) }}" target="_blank" rel="noopener" title="Open {{ $item['name'] }} full size">
                            <img src="{{ $fileUrl($item, true) }}" alt="{{ $item['name'] }}" loading="lazy"
                                 class="mx-auto max-h-[80vh] w-auto max-w-full rounded-md border border-line">
                        </a>
                    @else
                        <p class="text-ink-2">{{ $item['name'] }} is outside the project folder, so it can't be shown.</p>
                    @endif
                @elseif ($item['kind'] === 'markdown')
                    <div class="prose-dark">{!! $item['html'] !!}</div>
                @else
                    <pre class="whitespace-pre-wrap break-words font-mono text-[13px] leading-relaxed text-ink">{{ $item['text'] }}</pre>
                @endif
                <figcaption class="mt-2 flex flex-wrap items-baseline gap-x-3 text-xs text-ink-3">
                    <span class="font-mono">{{ $item['name'] }}</span>
                    @if (! empty($item['truncated']))<span>Cut short here.</span>@endif
                    @if ($item['kind'] === 'image' && $fileUrl($item))
                        <a href="{{ $fileUrl($item) }}" target="_blank" rel="noopener" class="underline hover:text-ink">Full size ↗</a>
                    @elseif ($item['kind'] === 'markdown' && $item['link'] !== null)
                        <a href="{{ route('doc', ['slug' => $project->slug, 'f' => $item['link']]) }}" class="underline hover:text-ink">Open</a>
                    @endif
                </figcaption>
            </figure>
        @endforeach
    </div>
@endif
