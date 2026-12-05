@props([
    'variant' => 'neutral',
    'dot' => false,
    'icon' => null,
])

@php
    $variants = [
        'neutral' => ['bg-stone-100 text-stone-700 ring-stone-200/70', 'bg-stone-400'],
        'brand' => ['bg-brand-50 text-brand-700 ring-brand-200/70', 'bg-brand-500'],
        'success' => ['bg-emerald-50 text-emerald-700 ring-emerald-200/70', 'bg-emerald-500'],
        'warning' => ['bg-amber-50 text-amber-700 ring-amber-200/70', 'bg-amber-500'],
        'danger' => ['bg-rose-50 text-rose-700 ring-rose-200/70', 'bg-rose-500'],
        'info' => ['bg-sky-50 text-sky-700 ring-sky-200/70', 'bg-sky-500'],
    ];

    [$colors, $dotColor] = $variants[$variant] ?? $variants['neutral'];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset', $colors]) }}>
    @if ($dot)
        <span class="size-1.5 rounded-full {{ $dotColor }}"></span>
    @elseif ($icon)
        <x-admin.icon :name="$icon" class="size-3.5" />
    @endif
    {{ $slot }}
</span>
