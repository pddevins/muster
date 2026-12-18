@if (! $data['connected'] || ! empty($data['missing_scope']))
    <x-google-prompt :data="$data" what="packages on their way, read from shipping mail in Gmail" />
@else
    @php $shipments = collect($data['shipments']); @endphp
    @if ($shipments->isEmpty())
        <p class="text-ink-3">No packages on the way. Muster reads shipping mail from the last 30 days.</p>
    @elseif ($mode === 'card')
        <div class="space-y-2">
            @foreach ($shipments->take(4) as $s)
                <div wire:key="pkg-{{ $s['key'] }}"><x-package :s="$s" :when="true" /></div>
            @endforeach
            @if ($shipments->count() > 4)<p class="text-xs text-ink-3">and {{ $shipments->count() - 4 }} more</p>@endif
        </div>
    @else
        <div>
            @foreach ($shipments as $s)
                <div wire:key="pkg-{{ $s['key'] }}" class="py-2 border-t border-line first:border-0 grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <x-package :s="$s" :when="true" />
                    <div class="text-xs text-ink-3 sm:text-right">
                        @if ($s['tracking'])<span class="font-mono">{{ $s['tracking'] }}</span>@elseif ($s['order'])Order {{ $s['order'] }}@endif
                        <a href="{{ $s['gmail_url'] }}" target="_blank" rel="noopener" class="block hover:underline truncate max-w-80" title="{{ $s['subject'] }}">
                            {{ $s['emails'] === 1 ? 'Email' : 'Latest of '.$s['emails'].' emails' }} {{ \Carbon\Carbon::parse($s['updated'])->diffForHumans(short: true) }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endif
