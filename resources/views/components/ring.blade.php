@props(['percent' => 0, 'size' => 64, 'stroke' => 6, 'color' => '#338ced', 'label' => null])
@php
    $r = ($size - $stroke) / 2;
    $c = 2 * M_PI * $r;
    $p = max(0, min(100, (int) $percent));
@endphp
<div class="relative shrink-0" style="width: {{ $size }}px; height: {{ $size }}px" role="img" aria-label="{{ $label ?? $p.'% complete' }}">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 {{ $size }} {{ $size }}" class="-rotate-90">
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $r }}" fill="none" stroke="currentColor" class="text-line" stroke-width="{{ $stroke }}"/>
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $r }}" fill="none" stroke="{{ $color }}" stroke-width="{{ $stroke }}"
                stroke-linecap="round" stroke-dasharray="{{ $c }}" stroke-dashoffset="{{ $c * (1 - $p / 100) }}"/>
    </svg>
    <div class="absolute inset-0 grid place-items-center font-semibold tabular-nums" style="font-size: {{ max(11, $size / 4.5) }}px">{{ $p }}%</div>
</div>
