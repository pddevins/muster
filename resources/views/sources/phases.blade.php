@php
    $color = $project->color;
    $pill = ['done' => 'text-good-text', 'active' => 'text-s1', 'review' => 'text-warning', 'planned' => 'text-ink-3'];
@endphp
<div class="flex items-center gap-4">
    <x-ring :percent="$data['percent']" :color="$color" :size="$mode === 'card' ? 56 : 84" label="{{ $data['done'] }} of {{ $data['total'] }} tasks" />
    <div class="min-w-0">
        <div class="text-ink-2 text-xs">{{ $data['done'] }} of {{ $data['total'] }} tasks across {{ count($data['phases']) }} phases</div>
        @if ($data['active'])
            <div class="mt-1 text-xs text-ink-3">Active phase</div>
            <div class="font-medium">{{ $data['active']['id'] }} {{ $data['active']['name'] }} <span class="text-ink-2 font-normal tabular-nums">{{ $data['active']['done'] }}/{{ $data['active']['total'] }}</span></div>
        @endif
        @if ($mode === 'card' && ($waiting = collect($data['lists'])->first()) && count($waiting['rows']))
            <div class="text-xs text-warning mt-1">{{ count($waiting['rows']) }} {{ \Illuminate\Support\Str::lower($waiting['title']) }}</div>
        @endif
    </div>
</div>

@if ($mode === 'full')
    <div class="mt-5 space-y-2.5">
        @foreach ($data['phases'] as $ph)
            <div class="grid grid-cols-[2.5rem_minmax(0,1fr)_4.5rem_3rem] items-center gap-3">
                <span class="text-ink-2 tabular-nums">{{ $ph['id'] }}</span>
                <div class="min-w-0">
                    <div class="truncate {{ $ph['status'] === 'active' ? 'font-medium' : '' }}">{{ $ph['name'] }}</div>
                    <x-meter :percent="$ph['percent']" :color="$color" :height="4" />
                </div>
                <span class="text-xs {{ $pill[$ph['status']] ?? 'text-ink-2' }}">{{ $ph['status'] }}</span>
                <span class="text-right tabular-nums text-ink-2">{{ $ph['done'] }}/{{ $ph['total'] }}</span>
            </div>
        @endforeach
    </div>
    @foreach ($data['lists'] as $list)
        <div class="mt-6">
            <div class="text-xs text-ink-2 mb-2">{{ $list['title'] }}</div>
            @forelse ($list['rows'] as $row)
                <div class="py-1.5 border-t border-line first:border-0">
                    <span class="text-ink-2 tabular-nums mr-1">{{ $row[0] }}</span> <span class="font-medium">{{ $row[1] ?? '' }}</span>
                    @if (isset($row[2]))<div class="text-xs text-ink-2">{{ $row[2] }}</div>@endif
                </div>
            @empty
                <p class="text-ink-3">Nothing here.</p>
            @endforelse
        </div>
    @endforeach
@endif
