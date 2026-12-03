@php
    $palette = ['Evaluated' => '#338ced', 'Applied' => '#00a888', 'Responded' => '#9887ef', 'Interview' => '#e76624',
                'Offer' => '#0aac23', 'Rejected' => '#eb6263', 'Discarded' => '#6f6f6f', 'SKIP' => '#474747'];
    $doc = fn ($path) => $path ? route('doc', ['slug' => $project->slug, 'f' => $path]) : null;
    $tiles = [
        ['label' => 'In flight', 'value' => $data['live'], 'hint' => 'applied, responded or interviewing'],
        ['label' => 'Applied, last 7 days', 'value' => $data['applied_7d'], 'hint' => $data['applied_30d'].' in 30 days'],
        ['label' => 'Interviews active', 'value' => count($data['interviews']), 'hint' => 'rounds not yet closed'],
        ['label' => 'Shortlist', 'value' => $data['shortlist']['open'], 'hint' => $data['shortlist']['rebuilt'] ? 'rebuilt '.\Carbon\Carbon::parse($data['shortlist']['rebuilt'])->format('M j') : 'open, not applied'],
    ];
@endphp

<div class="grid grid-cols-2 {{ $mode === 'full' ? 'sm:grid-cols-4' : '' }} gap-3">
    @foreach ($tiles as $t)
        <div class="rounded-lg bg-raised/60 px-3 py-2">
            <div class="text-ink-2 text-xs">{{ $t['label'] }}</div>
            <div class="text-2xl font-semibold tabular-nums">{{ number_format($t['value']) }}</div>
            @if ($mode === 'full')<div class="text-ink-3 text-xs">{{ $t['hint'] }}</div>@endif
        </div>
    @endforeach
</div>

@if ($mode === 'card')
    @if ($data['interviews'])
        <div class="mt-3 space-y-1">
            @foreach (array_slice($data['interviews'], 0, 2) as $iv)
                <div class="flex justify-between gap-2"><span class="truncate"><span class="text-s2">●</span> {{ $iv['company'] }} · {{ $iv['round'] }}</span><span class="text-ink-2 shrink-0">{{ $iv['status'] }}@if (($iv['on_calendar'] ?? null) === false) <span class="text-warning" title="Not on your calendar">⚠</span>@endif</span></div>
            @endforeach
        </div>
    @endif
    <div class="mt-3 text-xs text-ink-2">Top of the shortlist</div>
    <ol class="mt-1 space-y-1">
        @foreach (array_slice($data['shortlist']['rows'], 0, 3) as $row)
            <li class="flex justify-between gap-2"><span class="truncate">{{ $row['company'] }} <span class="text-ink-2">· {{ $row['role'] }}</span></span><span class="tabular-nums text-ink-2 shrink-0">{{ $row['score'] }}</span></li>
        @endforeach
    </ol>
@else
    {{-- Tracker by status: one whole split into parts --}}
    <div class="mt-6">
        <div class="flex justify-between text-xs text-ink-2 mb-2"><span>Tracker by status</span><span>{{ $data['total'] }} rows</span></div>
        <div class="flex h-2 gap-[2px]" role="img" aria-label="Tracker rows by status">
            @foreach ($data['counts'] as $status => $n)
                @if ($n > 0)
                    <div class="h-full rounded-full first:rounded-l-full" style="flex: {{ $n }} 1 0; background: {{ $palette[$status] ?? '#6f6f6f' }}" title="{{ $status }}: {{ $n }}"></div>
                @endif
            @endforeach
        </div>
        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
            @foreach ($data['counts'] as $status => $n)
                <span class="inline-flex items-center gap-1.5 text-ink-2"><span class="size-2 rounded-full" style="background: {{ $palette[$status] ?? '#6f6f6f' }}"></span>{{ $status }} <span class="text-ink tabular-nums">{{ $n }}</span></span>
            @endforeach
        </div>
    </div>

    {{-- Applications per week --}}
    @php $max = max(1, max(array_column($data['weeks'], 'count'))); @endphp
    <div class="mt-6">
        <div class="text-xs text-ink-2 mb-2">Applications submitted per week</div>
        <div class="flex items-end gap-2 h-24 border-b border-axis">
            @foreach ($data['weeks'] as $wk)
                <div class="group relative flex-1 h-full flex items-end justify-center">
                    <div class="w-full max-w-8 rounded-t bg-s3" style="height: {{ $wk['count'] ? max(4, $wk['count'] / $max * 100) : 0 }}%"></div>
                    <div class="pointer-events-none absolute -top-7 hidden group-hover:block whitespace-nowrap rounded bg-raised border border-line px-2 py-0.5 text-xs">Week of {{ $wk['label'] }}: {{ $wk['count'] }}</div>
                </div>
            @endforeach
        </div>
        <div class="flex gap-2 mt-1 text-[11px] text-ink-3">
            @foreach ($data['weeks'] as $wk)<div class="flex-1 text-center">{{ $wk['label'] }}</div>@endforeach
        </div>
    </div>

    <div class="mt-6">
        <div class="text-xs text-ink-2 mb-2">Interviews in flight</div>
        @forelse ($data['interviews'] as $iv)
            <div class="flex flex-wrap justify-between gap-x-4 py-1.5 border-t border-line first:border-0">
                <div><span class="font-medium">{{ $iv['company'] }}</span> <span class="text-ink-2">{{ $iv['role'] }}</span></div>
                <div class="text-ink-2">{{ $iv['round'] }}@if ($iv['when']) · {{ $iv['when'] }}@endif · <span class="text-s2">{{ $iv['status'] }}</span></div>
                @if (($data['calendar']['connected'] ?? false) && array_key_exists('on_calendar', $iv))
                    <div class="w-full text-xs">
                        @if ($iv['on_calendar'] === true)
                            <a href="{{ $iv['event']['link'] }}" target="_blank" rel="noopener" class="text-good-text hover:underline">✓ On your calendar: {{ $iv['event']['title'] }}, {{ \Carbon\Carbon::parse($iv['event']['start'])->format('D M j g:i a') }}</a>
                        @elseif ($iv['on_calendar'] === false)
                            <span class="text-warning">⚠ Not on your calendar for {{ \Carbon\Carbon::parse($iv['date'])->format('D M j') }}</span>
                        @elseif (! $iv['date'])
                            <span class="text-ink-3">No date yet, so nothing to check on the calendar</span>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="text-ink-3">None right now.</p>
        @endforelse
        @if (! empty($data['calendar']['unlogged']))
            <div class="mt-3 rounded-md border border-warning/40 bg-warning/10 px-3 py-2">
                <div class="text-xs text-warning">⚠ On your calendar in the next {{ $data['calendar']['days'] }} days but not logged in active-interviews.md</div>
                @foreach ($data['calendar']['unlogged'] as $u)
                    <a href="{{ $u['link'] }}" target="_blank" rel="noopener" class="mt-1 flex justify-between gap-3 hover:underline">
                        <span class="truncate">{{ $u['title'] }} <span class="text-ink-2">· #{{ $u['id'] }} {{ $u['company'] }}, tracker says {{ $u['status'] }}</span></span>
                        <span class="shrink-0 text-ink-2">{{ \Carbon\Carbon::parse($u['start'])->format('D M j g:i a') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
        @if (! empty($data['calendar']['error']))<p class="mt-2 text-xs text-critical-text">⚠ Calendar check failed: {{ $data['calendar']['error'] }}</p>@endif
    </div>

    <div class="mt-6">
        <div class="flex justify-between text-xs text-ink-2 mb-2"><span>Shortlist, top {{ count($data['shortlist']['rows']) }} of {{ $data['shortlist']['open'] }}</span><a href="{{ $doc('data/shortlist.md') }}" class="underline">Full shortlist</a></div>
        <table class="w-full text-left">
            <thead class="text-ink-3 text-xs"><tr><th class="font-normal pb-1">#</th><th class="font-normal pb-1">Company</th><th class="font-normal pb-1">Role</th><th class="font-normal pb-1 text-right">Score</th><th class="font-normal pb-1 text-right hidden md:table-cell">Comp</th></tr></thead>
            <tbody>
            @foreach ($data['shortlist']['rows'] as $row)
                <tr class="border-t border-line">
                    <td class="py-1.5 pr-2 tabular-nums text-ink-2">{{ $row['rank'] }}</td>
                    <td class="py-1.5 pr-2 font-medium">@if ($row['report'])<a href="{{ $doc($row['report']) }}" class="hover:underline">{{ $row['company'] }}</a>@else{{ $row['company'] }}@endif</td>
                    <td class="py-1.5 pr-2 text-ink-2">{{ $row['role'] }}</td>
                    <td class="py-1.5 text-right tabular-nums">{{ $row['score'] }}</td>
                    <td class="py-1.5 pl-3 text-right text-ink-2 hidden md:table-cell whitespace-nowrap">{{ $row['comp'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6">
        <div class="text-xs text-ink-2 mb-2">Latest status changes</div>
        @foreach ($data['recent'] as $e)
            <div class="flex justify-between gap-3 py-1 border-t border-line first:border-0">
                <span class="truncate"><span class="text-ink-3 tabular-nums">#{{ $e['id'] }}</span> {{ $e['company'] }} <span class="text-ink-2">{{ $e['role'] }}</span></span>
                <span class="shrink-0 text-ink-2">{{ $e['from'] }} → <span style="color: {{ $palette[$e['to']] ?? '#9c9c9c' }}">{{ $e['to'] }}</span> · {{ \Carbon\Carbon::parse($e['date'])->format('M j') }}</span>
            </div>
        @endforeach
    </div>
@endif
