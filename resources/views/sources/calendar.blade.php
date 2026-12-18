@if (! $data['connected'])
    <x-google-prompt :data="$data" what="your next few days from Google Calendar" />
@else
    @php
        $tz = config('muster.timezone');
        $span = $mode === 'card' ? (int) ($options['compact_days'] ?? 3) : (int) ($options['days'] ?? 7);
        $start = now($tz)->startOfDay();
        $last = $start->copy()->addDays($span - 1)->toDateString();
        $packages = collect($data['packages'] ?? []);
        // Packages with a day in view go in its cell; the rest (no date yet, late, later) go below.
        $packagesByDay = $packages->filter(fn ($p) => $p['day'] && ! $p['late'] && $p['day'] <= $last)->groupBy('day');
        $otherPackages = $packages->reject(fn ($p) => $p['day'] && ! $p['late'] && $p['day'] <= $last);
    @endphp
    <div class="grid gap-3 sm:grid-cols-2 {{ $mode === 'card' ? 'lg:grid-cols-'.min($span, 3) : '2xl:grid-cols-3' }}">
        @for ($d = 0; $d < $span; $d++)
            @php $day = $start->copy()->addDays($d); $events = $data['days'][$day->toDateString()] ?? []; @endphp
            <div class="rounded-lg bg-raised/40 px-3 py-2 min-h-20">
                <div class="text-xs {{ $d === 0 ? 'text-s1 font-medium' : 'text-ink-2' }}">{{ $d === 0 ? 'Today' : ($d === 1 ? 'Tomorrow' : $day->format('l')) }} · {{ $day->format('M j') }}</div>
                @forelse ($events as $e)
                    <div class="mt-2">
                        <span class="block text-[11px] tabular-nums text-ink-2">{{ $e['all_day'] ? 'All day' : \Carbon\Carbon::parse($e['start'])->setTimezone($tz)->format('g:i a') }}</span>
                        <span class="block min-w-0">
                            <a href="{{ $e['link'] }}" target="_blank" rel="noopener" class="hover:underline line-clamp-2">{{ $e['title'] }}</a>
                            @if ($e['career'])
                                <a href="{{ $e['career']['slug'] ? route('project', $e['career']['slug']) : '#' }}" wire:navigate
                                   class="mt-0.5 flex w-fit items-center gap-1 rounded bg-s2/15 px-1.5 text-[11px] text-ink hover:bg-s2/25"
                                   title="Tracker row #{{ $e['career']['id'] }}: {{ $e['career']['role'] }}">
                                    <span class="size-1.5 rounded-full bg-s2"></span>#{{ $e['career']['id'] }} {{ $e['career']['company'] }} · {{ $e['career']['status'] }}
                                </a>
                                @if ($e['career']['stale'])<span class="block text-[11px] text-warning">⚠ Tracker still says {{ $e['career']['status'] }}</span>@endif
                            @endif
                            @if ($e['meet'])<a href="{{ $e['meet'] }}" target="_blank" rel="noopener" class="text-xs text-s1 hover:underline">Join call</a>@endif
                        </span>
                    </div>
                @empty
                    @if (empty($packagesByDay[$day->toDateString()]))
                        <div class="mt-1.5 text-ink-3 text-xs">Nothing scheduled</div>
                    @endif
                @endforelse
                @foreach ($packagesByDay[$day->toDateString()] ?? [] as $p)
                    <div class="mt-2" wire:key="pkg-{{ $p['key'] }}"><x-package :s="$p" /></div>
                @endforeach
            </div>
        @endfor
    </div>
    @if ($otherPackages->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2">
            @foreach ($otherPackages as $p)
                <div class="max-w-72" wire:key="pkg-{{ $p['key'] }}"><x-package :s="$p" :when="true" /></div>
            @endforeach
        </div>
    @endif
@endif
