@if (! $data['connected'] || ! empty($data['missing_scope']))
    <x-google-prompt :data="$data" what="application confirmations, interview requests and rejections from Gmail" />
@else
    @php
        $labels = ['submitted' => ['Submitted', '#00a888'], 'interview' => ['Interview', '#e76624'], 'rejection' => ['Rejection', '#eb6263']];
    @endphp
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
        @foreach ($labels as $key => [$label, $color])
            <span class="inline-flex items-center gap-1.5 text-ink-2"><span class="size-2 rounded-full" style="background: {{ $color }}"></span>{{ $label }} <span class="text-ink tabular-nums">{{ $data['counts'][$key] ?? 0 }}</span></span>
        @endforeach
        @if ($data['mismatches'])
            <span class="text-warning">⚠ {{ $data['mismatches'] }} disagree{{ $data['mismatches'] === 1 ? 's' : '' }} with the tracker</span>
        @endif
    </div>
    @if ($mode === 'full')
        <div class="mt-4">
            @forelse ($data['messages'] as $m)
                <div wire:key="msg-{{ $m['id'] }}" class="py-2 border-t border-line first:border-0 -mx-2 px-2 rounded hover:bg-raised/40">
                <a href="{{ $m['gmail_url'] }}" target="_blank" rel="noopener" class="block">
                    <div class="flex items-center gap-2">
                        <span class="text-[11px] rounded px-1.5 py-px" style="background: color-mix(in srgb, {{ $labels[$m['signal']][1] }} 22%, transparent)">{{ $labels[$m['signal']][0] }}</span>
                        <span class="font-medium truncate">{{ $m['sender'] }}</span>
                        <span class="ml-auto text-xs text-ink-3 shrink-0">{{ $m['date'] ? \Carbon\Carbon::parse($m['date'])->diffForHumans(short: true) : '' }}</span>
                    </div>
                    <div class="truncate">{{ $m['subject'] }}</div>
                </a>
                    @if (! $m['app'] && $data['can_fix'] && $m['signal'] !== 'interview')
                        <div class="mt-0.5 text-xs text-ink-3">No tracker row for this company</div>
                    @endif
                    @if ($m['app'])
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs {{ $m['mismatch'] ? 'text-warning' : 'text-ink-3' }}">
                            <span>{{ $m['mismatch'] ? '⚠ ' : '' }}Tracker #{{ $m['app']['id'] }} {{ $m['app']['company'] }}, {{ \Illuminate\Support\Str::limit($m['app']['role'], 40) }}: {{ $m['app']['status'] }}</span>
                            @if ($m['mismatch'] && $m['suggest'] && $data['can_fix'] && $mode === 'full')
                                @php
                                    $confirm = 'Change tracker row #'.$m['app']['id'].' ('.$m['app']['company'].', '.\Illuminate\Support\Str::limit($m['app']['role'], 50).') from '.$m['app']['status'].' to ';
                                @endphp
                                <span class="inline-flex items-center gap-1.5"
                                      x-data="{ status: @js($m['suggest']) }">
                                    <label class="sr-only" for="status-{{ $m['id'] }}">New tracker status</label>
                                    <select id="status-{{ $m['id'] }}" x-model="status"
                                            class="rounded border border-line bg-surface px-1 py-0.5 text-ink">
                                        @foreach ($data['states'] ?? [$m['suggest']] as $state)
                                            @continue($state === $m['app']['status'])
                                            <option value="{{ $state }}">{{ $state }}{{ $state === $m['suggest'] ? ' (suggested)' : '' }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button"
                                            x-on:click="confirm(@js($confirm) + status + '?\n\nThis runs career-ops set-status.mjs and adds a note citing this email.') && $wire.act('set-status', { message: @js($m['id']), status })"
                                            wire:loading.attr="disabled"
                                            class="rounded border border-warning/50 px-2 py-0.5 text-ink hover:bg-warning/15 disabled:opacity-50">
                                        Set
                                    </button>
                                </span>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-ink-3">No matching mail in this window.</p>
            @endforelse
        </div>
    @endif
@endif
