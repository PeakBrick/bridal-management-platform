{{-- Half-circle gauge for a single percentage, e.g. a target or utilisation rate. --}}
@props([
    'value' => 0,
    'label' => null,
    'caption' => null,
])

@php
    $percent = max(0, min(100, (float) $value));
@endphp

<div {{ $attributes->class(['relative mx-auto aspect-[2/1] w-full max-w-60']) }}>
    <svg viewBox="0 0 100 52" class="size-full overflow-visible" role="img" aria-label="{{ $label }} {{ round($percent) }}%">
        <path d="M 8 50 A 42 42 0 0 1 92 50" pathLength="100" fill="none" stroke="var(--color-brand-100)" stroke-width="10" stroke-linecap="round" />
        <path
            d="M 8 50 A 42 42 0 0 1 92 50"
            pathLength="100"
            fill="none"
            stroke="var(--color-brand-500)"
            stroke-width="10"
            stroke-linecap="round"
            stroke-dasharray="{{ $percent }} 100"
            class="transition-[stroke-dasharray] duration-700"
        />
    </svg>

    <div class="absolute inset-x-0 bottom-0 flex flex-col items-center">
        <p class="text-3xl font-semibold tracking-tight text-stone-900 tabular-nums">{{ \Illuminate\Support\Number::format($percent, maxPrecision: 1) }}%</p>
        @if ($caption)
            <p class="text-xs text-stone-500">{{ $caption }}</p>
        @endif
    </div>
</div>
