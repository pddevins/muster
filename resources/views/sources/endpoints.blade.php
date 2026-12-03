@php $allUp = $data['up'] === $data['total']; @endphp
<div class="flex items-center justify-between gap-3">
    <div class="font-medium {{ $allUp ? 'text-good-text' : 'text-critical-text' }}">{{ $allUp ? '✓' : '⚠' }} {{ $data['up'] }} of {{ $data['total'] }} services answering</div>
    <div class="text-xs text-ink-3">checked {{ \Carbon\Carbon::parse($data['checked_at'])->diffForHumans() }}</div>
</div>
<div class="mt-3 {{ $mode === 'card' ? 'flex flex-wrap gap-x-4 gap-y-1' : 'space-y-1.5' }}">
    @foreach ($data['endpoints'] as $e)
        @if ($mode === 'card')
            <span class="inline-flex items-center gap-1.5 {{ $e['up'] ? 'text-ink-2' : 'text-critical-text' }}" title="{{ $e['url'] }}">
                <span class="size-2 rounded-full {{ $e['up'] ? 'bg-good' : 'bg-critical' }}"></span>{{ $e['name'] }}{{ $e['up'] ? '' : ' (down)' }}
            </span>
        @else
            <div class="flex items-center gap-3 py-1 border-t border-line first:border-0">
                <span class="size-2 rounded-full shrink-0 {{ $e['up'] ? 'bg-good' : 'bg-critical' }}"></span>
                <a href="{{ $e['url'] }}" target="_blank" rel="noopener" class="font-medium hover:underline">{{ $e['name'] }}</a>
                <span class="font-mono text-xs text-ink-3 truncate hidden sm:inline">{{ $e['url'] }}</span>
                <span class="ml-auto text-xs tabular-nums {{ $e['up'] ? 'text-ink-2' : 'text-critical-text' }}">{{ $e['up'] ? 'HTTP '.$e['code'].' · '.$e['ms'].' ms' : 'down: '.$e['error'] }}</span>
            </div>
        @endif
    @endforeach
</div>
