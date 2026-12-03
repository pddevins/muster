@php use App\Muster\Format; @endphp
@if (! $data['configured'])
    <p class="text-ink-2">Waiting on a read-only SSH key for <span class="font-mono text-xs">{{ $data['host'] }}</span>. No key at <span class="font-mono text-xs">{{ $data['key'] }}</span> yet. The setup steps are in the README, under "Proxmox".</p>
@else
    @php
        $running = collect($data['guests'])->where('status', 'running')->count();
        $color = $project->color;
        $memPct = $data['maxmem'] ? $data['mem'] / $data['maxmem'] * 100 : 0;
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="font-medium {{ $data['problems'] ? 'text-warning' : 'text-good-text' }}">
            {{ $data['problems'] ? '⚠ '.count($data['problems']).' '.\Illuminate\Support\Str::plural('problem', count($data['problems'])) : '✓ Healthy' }}
            <span class="text-ink-2 font-normal">· {{ $running }} of {{ count($data['guests']) }} guests running</span>
        </div>
        <div class="text-xs text-ink-3">{{ $data['node'] }} · PVE {{ $data['version'] }} · up {{ Format::duration($data['uptime']) }}</div>
    </div>

    @if ($data['problems'])
        <ul class="mt-2 space-y-0.5 text-warning">
            @foreach (array_slice($data['problems'], 0, $mode === 'card' ? 3 : 20) as $p)<li>⚠ {{ $p['text'] }}</li>@endforeach
        </ul>
    @endif

    <div class="mt-3 grid grid-cols-2 gap-3 text-xs">
        <div><div class="flex justify-between text-ink-2"><span>CPU ({{ $data['cpus'] }} cores)</span><span class="tabular-nums text-ink">{{ round($data['cpu'] * 100) }}%</span></div><x-meter :percent="$data['cpu'] * 100" :color="$color" :height="4" /></div>
        <div><div class="flex justify-between text-ink-2"><span>Memory</span><span class="tabular-nums text-ink">{{ Format::bytes($data['mem']) }} / {{ Format::bytes($data['maxmem']) }}</span></div><x-meter :percent="$memPct" :color="$color" :height="4" /></div>
    </div>

    @if ($mode === 'full')
        <div class="mt-5 text-xs text-ink-2 mb-1">Guests</div>
        <table class="w-full text-left">
            <thead class="text-xs text-ink-3"><tr><th class="font-normal pb-1">ID</th><th class="font-normal pb-1">Name</th><th class="font-normal pb-1 text-right">CPU</th><th class="font-normal pb-1 text-right">Memory</th><th class="font-normal pb-1 text-right">Last backup</th></tr></thead>
            <tbody>
            @foreach ($data['guests'] as $g)
                <tr class="border-t border-line">
                    <td class="py-1.5 pr-2 tabular-nums text-ink-2">{{ $g['vmid'] }}</td>
                    <td class="py-1.5 pr-2">
                        <span class="inline-block size-2 rounded-full mr-1 {{ $g['status'] === 'running' ? 'bg-good' : ($g['onboot'] ? 'bg-critical' : 'bg-axis') }}" title="{{ $g['status'] }}"></span>
                        {{ $g['name'] }} <span class="text-xs text-ink-3">{{ $g['type'] }}{{ $g['status'] !== 'running' ? ', '.$g['status'] : '' }}</span>
                    </td>
                    <td class="py-1.5 pr-2 text-right tabular-nums text-ink-2">{{ $g['status'] === 'running' ? round(($g['cpu'] ?? 0) * 100).'%' : '-' }}</td>
                    <td class="py-1.5 pr-2 text-right tabular-nums text-ink-2 whitespace-nowrap">{{ $g['status'] === 'running' ? Format::bytes($g['mem']).' / '.Format::bytes($g['maxmem']) : '-' }}</td>
                    <td class="py-1.5 text-right tabular-nums whitespace-nowrap {{ $g['backup_days'] === null || $g['backup_days'] > 8 ? 'text-warning' : 'text-ink-2' }}">
                        {{ $g['backup'] ? \Carbon\Carbon::createFromTimestamp($g['backup'])->diffForHumans(short: true) : 'never' }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <div>
                <div class="text-xs text-ink-2 mb-2">Storage</div>
                <div class="space-y-2">
                    @foreach ($data['storage'] as $st)
                        @php $pct = $st['total'] ? $st['used'] / $st['total'] * 100 : 0; @endphp
                        <div>
                            <div class="flex justify-between text-xs"><span>{{ $st['name'] }} <span class="text-ink-3">{{ $st['type'] }}</span></span><span class="tabular-nums text-ink-2">{{ Format::bytes($st['used']) }} / {{ Format::bytes($st['total']) }}</span></div>
                            <x-meter :percent="$pct" :color="$pct > 90 ? '#dc3c3d' : ($pct > 75 ? '#fbb315' : $color)" :height="4" />
                        </div>
                    @endforeach
                    @foreach ($data['zfs']['pools'] as $pool)
                        <div class="text-xs {{ $pool['health'] === 'ONLINE' ? 'text-good-text' : 'text-critical-text' }}">{{ $pool['health'] === 'ONLINE' ? '✓' : '⚠' }} ZFS {{ $pool['name'] }} {{ $pool['health'] }} <span class="text-ink-3">· {{ $data['zfs']['summary'] }}</span></div>
                    @endforeach
                </div>
            </div>
            <div>
                <div class="text-xs text-ink-2 mb-2">Host timers</div>
                @foreach ($data['timers'] as $t)
                    <div class="flex justify-between gap-3 py-1 border-t border-line first:border-0">
                        <span>
                            <span class="{{ ! $t['enabled'] ? 'text-ink-3' : ($t['result'] === 'success' ? 'text-good-text' : 'text-critical-text') }}">{{ ! $t['enabled'] ? '○' : ($t['result'] === 'success' ? '✓' : '⚠') }}</span>
                            {{ $t['name'] }}@if (! $t['enabled']) <span class="text-xs text-ink-3">disabled</span>@endif
                        </span>
                        <span class="text-xs text-ink-2 text-right">
                            {{ $t['running'] ? 'running now' : ($t['last'] ? 'ran '.\Carbon\Carbon::createFromTimestamp($t['last'])->diffForHumans(short: true) : 'never ran') }}
                            @if ($t['next'])· next {{ \Carbon\Carbon::createFromTimestamp($t['next'])->setTimezone(config('muster.timezone'))->format('D g:i a') }}@endif
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="mt-3 text-xs text-ink-3">Checked {{ \Carbon\Carbon::parse($data['checked_at'])->diffForHumans() }}</div>
    @endif
@endif
