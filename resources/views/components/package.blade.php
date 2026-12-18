@props(['s', 'when' => false])
{{-- One package: what it is, its status (always as words, with an icon when it's good or bad news), and optionally its day. --}}
@php
    [$tone, $icon] = match (true) {
        $s['status'] === 'problem' => ['text-critical-text', '⚠'],
        $s['late'] => ['text-warning', '⚠'],
        $s['status'] === 'delivered' => ['text-good-text', '✓'],
        $s['status'] === 'out_for_delivery' => ['text-s1', '→'],
        default => ['text-ink-2', ''],
    };
    $status = \App\Plugins\Google\GmailShipments::STATUS_LABELS[$s['status']];
    if ($s['late'] && $s['status'] !== 'problem') {
        $status = 'Late, was due '.\Carbon\Carbon::parse($s['eta'])->format('M j');
    }
    $number = $s['tracking'] ? trim(($s['carrier'] ?? '').' ···'.substr($s['tracking'], -4)) : $s['carrier'];
@endphp
<span class="block min-w-0">
    <a href="{{ $s['track_url'] ?? $s['gmail_url'] }}" target="_blank" rel="noopener" class="flex items-start gap-1.5 hover:underline"
       title="{{ $s['track_url'] ? 'Track with '.$s['carrier'] : 'Open the email' }}: {{ $s['subject'] }}">
        <span aria-hidden="true">📦</span><span class="line-clamp-2">{{ $s['label'] }}</span>
    </a>
    <span class="block text-[11px] {{ $tone }}">
        @if ($icon)<span aria-hidden="true">{{ $icon }}</span> @endif{{ $status }}@if ($when) · {{ $s['day'] ? \Carbon\Carbon::parse($s['day'])->format('D, M j') : 'no date yet' }}@endif
        @if ($number)<span class="text-ink-3"> · {{ $number }}</span>@endif
    </span>
</span>
