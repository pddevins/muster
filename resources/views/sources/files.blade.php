{{-- Every file in a folder. Markdown opens in the doc viewer; images, PDFs and text open in a new tab. --}}
@php
    $href = fn ($f) => match (true) {
        $f['link'] === null => null,
        $f['kind'] === 'markdown' => route('doc', ['slug' => $project->slug, 'f' => $f['link']]),
        default => route('file', ['slug' => $project->slug, 'f' => $f['link'], 'v' => $f['mtime']]),
    };
    $size = fn (int $b) => $b >= 1048576 ? round($b / 1048576, 1).' MB' : ($b >= 1024 ? round($b / 1024).' KB' : $b.' B');
    $count = count($data['files']);
@endphp
@if ($mode === 'card')
    <div class="text-xs text-ink-2">{{ $count }} {{ \Illuminate\Support\Str::plural('file', $count) }}</div>
    @if ($data['newest'])
        @php $n = $data['newest']; $h = $href($n); @endphp
        <div class="mt-1 text-xs text-ink-3">Last changed</div>
        <div class="flex justify-between gap-3">
            @if ($h)<a href="{{ $h }}" @if ($n['kind'] !== 'markdown') target="_blank" rel="noopener" @endif class="truncate hover:underline">{{ $n['path'] }}</a>@else<span class="truncate">{{ $n['path'] }}</span>@endif
            <span class="text-xs text-ink-3 shrink-0">{{ \Carbon\Carbon::createFromTimestamp($n['mtime'])->diffForHumans(short: true) }}</span>
        </div>
    @endif
@else
    @if (! $count)
        <p class="text-ink-2">Nothing here yet. Files you add to <code class="font-mono text-xs">{{ preg_replace('#^'.preg_quote(\App\Muster\ProjectRegistry::home(), '#').'(?=/|$)#', '~', $data['root']) }}</code> show up on the next refresh; markdown notes open in the viewer.</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($data['files'] as $f)
                @php $h = $href($f); @endphp
                <li class="flex items-baseline gap-3 py-1.5" wire:key="file-{{ md5($f['path']) }}">
                    <span class="w-10 shrink-0 font-mono text-[11px] uppercase text-ink-3">{{ $f['ext'] ?: 'file' }}</span>
                    @if ($h)
                        <a href="{{ $h }}" @if ($f['kind'] !== 'markdown') target="_blank" rel="noopener" @endif class="min-w-0 flex-1 truncate hover:underline">{{ $f['path'] }}</a>
                    @else
                        <span class="min-w-0 flex-1 truncate">{{ $f['path'] }}</span>
                    @endif
                    <span class="shrink-0 text-xs text-ink-3 tabular-nums">{{ $size($f['size']) }}</span>
                    <span class="w-16 shrink-0 text-right text-xs text-ink-3" title="{{ \Carbon\Carbon::createFromTimestamp($f['mtime'])->setTimezone(config('muster.timezone'))->format('Y-m-d H:i') }}">{{ \Carbon\Carbon::createFromTimestamp($f['mtime'])->diffForHumans(short: true) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
@endif
