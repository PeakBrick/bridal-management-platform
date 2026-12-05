@props([
    'value' => 0,
    'max' => 100,
    'size' => 'md',
])

@php
    $percent = $max > 0 ? max(0, min(100, $value / $max * 100)) : 0;
@endphp

<div
    role="progressbar"
    aria-valuenow="{{ $value }}"
    aria-valuemin="0"
    aria-valuemax="{{ $max }}"
    {{ $attributes->class(['w-full overflow-hidden rounded-full bg-brand-100/70', 'h-1.5' => $size === 'sm', 'h-2' => $size === 'md', 'h-3' => $size === 'lg']) }}
>
    <div class="h-full rounded-full bg-brand-500 transition-[width] duration-500" style="width: {{ $percent }}%"></div>
</div>
