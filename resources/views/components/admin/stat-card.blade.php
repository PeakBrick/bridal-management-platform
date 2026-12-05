@props([
    'label',
    'value',
    'icon' => null,
    'trend' => null,
    'trendLabel' => 'vs last month',
    'highlight' => false,
])

@php
    $isPositive = $trend !== null && $trend >= 0;
@endphp

<div {{ $attributes->class([
    'relative flex flex-col justify-between gap-6 overflow-hidden rounded-2xl p-5 shadow-xs ring-1',
    'bg-linear-to-br from-brand-100 via-brand-50 to-white ring-brand-200/70' => $highlight,
    'bg-white ring-stone-200/60' => ! $highlight,
]) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="text-sm font-medium text-stone-600">{{ $label }}</p>

        @if ($icon)
            <span @class([
                'grid size-9 place-items-center rounded-xl',
                'bg-brand-500 text-white shadow-sm shadow-brand-500/30' => $highlight,
                'bg-stone-50 text-stone-500 ring-1 ring-stone-200/70' => ! $highlight,
            ])>
                <x-admin.icon :name="$icon" class="size-[1.125rem]" />
            </span>
        @endif
    </div>

    <div class="flex items-end justify-between gap-3">
        <p class="text-2xl font-semibold tracking-tight text-stone-900 tabular-nums sm:text-[1.75rem]">{{ $value }}</p>

        @if ($trend !== null)
            <div class="text-right">
                <p @class([
                    'inline-flex items-center gap-0.5 text-xs font-semibold tabular-nums',
                    'text-emerald-600' => $isPositive,
                    'text-rose-600' => ! $isPositive,
                ])>
                    <x-admin.icon :name="$isPositive ? 'arrow-up-right' : 'arrow-down-right'" class="size-3.5" stroke-width="2.25" />
                    {{ ($isPositive ? '+' : '').\Illuminate\Support\Number::format($trend, maxPrecision: 1) }}%
                </p>
                <p class="text-[0.6875rem] text-stone-400">{{ $trendLabel }}</p>
            </div>
        @endif
    </div>

    {{ $slot }}
</div>
