@props(['percent' => 0, 'color' => '#338ced', 'height' => 6])
<div class="w-full rounded-full overflow-hidden" style="height: {{ $height }}px; background: color-mix(in srgb, {{ $color }} 22%, #191919)">
    <div class="h-full rounded-full" style="width: {{ max(0, min(100, $percent)) }}%; background: {{ $color }}"></div>
</div>
