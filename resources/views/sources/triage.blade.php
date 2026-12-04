{{--
    Triage table. Search, filter and sort run server-side on the widget's $ui state
    (App\Muster\Triage\Browse), so the 60 s poll keeps them; flags go through act('flag').
--}}
@php
    use App\Muster\Triage\Browse;
    use Illuminate\Support\Js;

    $L = $data['layout'];
    $b = Browse::apply($data['rows'], $ui ?? [], $L['types']);
    $u = $b['ui'];
    $c = $b['counts'];
    $triaged = $data['total'] - $c['untriaged'];
    $pct = $data['total'] ? (int) round($triaged / $data['total'] * 100) : 0;
    $set = fn (array $changes) => "\$set('ui', ".Js::from(array_merge($u, $changes)).')';
@endphp

@if ($mode === 'card')
    <div class="flex items-center gap-4">
        <x-ring :percent="$pct" :color="$project->color" :size="56" label="{{ $triaged }} of {{ $data['total'] }} triaged" />
        <div class="min-w-0">
            <div class="text-xs text-ink-2">{{ $triaged }} of {{ $data['total'] }} triaged</div>
            <div class="mt-1 flex flex-wrap gap-x-3 text-xs">
                @foreach (Browse::FLAGS as $f => [$label, $icon, $color])
                    @if ($c[$f])<span class="{{ $color }}">{{ $icon }} {{ $c[$f] }} {{ strtolower($label) }}</span>@endif
                @endforeach
            </div>
        </div>
    </div>
@else
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <input type="search" wire:model.live.debounce.250ms="ui.q" autocomplete="off" spellcheck="false"
               placeholder="Search {{ $data['total'] }} rows" aria-label="Search rows"
               class="min-w-48 flex-1 rounded-md border border-line bg-page px-3 py-1.5 text-sm text-ink placeholder:text-ink-3 focus:border-axis focus:outline-none">
        <div class="flex min-w-40 items-center gap-2 text-xs text-ink-2">
            <span class="tabular-nums whitespace-nowrap">{{ $triaged }} of {{ $data['total'] }} triaged</span>
            <span class="w-20"><x-meter :percent="$pct" :color="$project->color" :height="4" /></span>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap gap-1.5 text-xs" role="group" aria-label="Show">
        @foreach (['all' => ['All', '', ''], 'untriaged' => ['Untriaged', '○', 'text-ink-2']] + Browse::FLAGS as $f => [$label, $icon, $color])
            <button type="button" wire:click="{{ $set(['show' => $f, 'limit' => Browse::PAGE]) }}" aria-pressed="{{ $u['show'] === $f ? 'true' : 'false' }}"
                    @class(['rounded-md border px-2 py-1 tabular-nums', 'border-ink-2 bg-raised text-ink' => $u['show'] === $f, 'border-line text-ink-2 hover:text-ink' => $u['show'] !== $f])>
                @if ($icon)<span class="{{ $color }}" aria-hidden="true">{{ $icon }}</span>@endif {{ $label }} <span class="text-ink-3">{{ $c[$f] }}</span>
            </button>
        @endforeach
        <span class="ml-auto self-center text-ink-3">All hides discarded rows. Click a flag again to clear it.</span>
    </div>

    <div class="mt-3 overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-line text-left text-xs text-ink-2">
                    @foreach ([...$L['columns'], Browse::FLAG_COLUMN] as $col)
                        @php $active = $u['sort'] === $col; @endphp
                        <th scope="col" class="py-2 pr-3 font-normal whitespace-nowrap {{ $col === Browse::FLAG_COLUMN ? 'text-right' : '' }}"
                            aria-sort="{{ $active ? ($u['dir'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <button type="button" wire:click="{{ $set(Browse::nextSort($u, $col)) }}" class="inline-flex items-center gap-1 hover:text-ink {{ $active ? 'text-ink' : '' }}">
                                {{ $col === Browse::FLAG_COLUMN ? 'Flag' : $col }}
                                <span aria-hidden="true" class="text-ink-3">{{ $active ? ($u['dir'] === 'asc' ? '▲' : '▼') : '↕' }}</span>
                            </button>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($b['rows'] as $r)
                    <tr wire:key="row-{{ md5($r['key']) }}" @class(['border-b border-line/60 align-top', 'opacity-50' => $r['flag'] === 'discard'])>
                        @foreach ($L['columns'] as $i => $col)
                            @php $v = $r['cells'][$col] ?? ''; @endphp
                            <td @class(['py-2 pr-3', 'min-w-56' => $i === 0, 'text-ink-2' => $i > 0, 'whitespace-nowrap' => $i > 0 && mb_strlen($v) <= 20])>
                                @if ($i === 0)
                                    <div class="font-medium text-ink">{{ $v }}</div>
                                    @foreach ($L['detail'] as $d)
                                        @if (($r['cells'][$d] ?? '') !== '')
                                            <div class="mt-0.5 line-clamp-2 text-xs text-ink-2" title="{{ $r['cells'][$d] }}"><span class="text-ink-3">{{ $d }}:</span> {{ $r['cells'][$d] }}</div>
                                        @endif
                                    @endforeach
                                @elseif (in_array($col, $L['badge'], true) && $v !== '')
                                    <span class="inline-block whitespace-nowrap rounded border border-line bg-raised px-1.5 py-0.5 text-xs text-ink">{{ $v }}</span>
                                @else
                                    {{ $v }}
                                @endif
                            </td>
                        @endforeach
                        <td class="py-2 text-right whitespace-nowrap">
                            <div class="inline-flex gap-1" role="group" aria-label="Flag {{ $r['cells'][$L['columns'][0] ?? ''] ?? $r['key'] }}">
                                @foreach (Browse::FLAGS as $f => [$label, $icon, $color])
                                    @php $on = $r['flag'] === $f; @endphp
                                    @if ($data['editable'])
                                        <button type="button" wire:click="act('flag', { key: {{ Js::from($r['key']) }}, flag: '{{ $on ? '' : $f }}' })"
                                                wire:loading.attr="disabled" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                title="{{ $on ? 'Clear '.strtolower($label) : $label }}" aria-label="{{ $label }}"
                                                @class(['grid size-7 place-items-center rounded-md border transition-colors', "$color border-current bg-raised" => $on, 'border-line text-ink-3 hover:border-axis hover:text-ink' => ! $on])>
                                            <span aria-hidden="true">{{ $icon }}</span>
                                        </button>
                                    @elseif ($on)
                                        <span class="{{ $color }} text-xs">{{ $icon }} {{ $label }}</span>
                                    @endif
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($L['columns']) + 1 }}" class="py-6 text-center text-ink-2">
                        {{ $u['q'] !== '' ? 'Nothing matches "'.$u['q'].'".' : 'No rows here.' }}
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-3">
        <span class="tabular-nums">Showing {{ count($b['rows']) }} of {{ $b['matched'] }}</span>
        @if ($b['matched'] > count($b['rows']))
            <button type="button" wire:click="{{ $set(['limit' => $u['limit'] + Browse::PAGE]) }}" class="text-ink-2 underline hover:text-ink">Show {{ min(Browse::PAGE, $b['matched'] - count($b['rows'])) }} more</button>
        @endif
        @if ($L['other'])
            <span>Also searchable: {{ implode(', ', $L['other']) }}</span>
        @endif
        @if ($data['orphans'])
            <span class="text-warning">⚠ {{ $data['orphans'] }} saved {{ \Illuminate\Support\Str::plural('flag', $data['orphans']) }} for rows no longer in the file</span>
        @endif
        <span class="ml-auto font-mono">{{ $data['file'] }}</span>
    </div>
@endif
