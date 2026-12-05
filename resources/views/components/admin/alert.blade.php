@props([
    'variant' => 'info',
    'title' => null,
    'dismissible' => false,
])

@php
    $variants = [
        'info' => ['bg-sky-50 text-sky-800 ring-sky-200/70', 'info', 'text-sky-500'],
        'success' => ['bg-emerald-50 text-emerald-800 ring-emerald-200/70', 'check-circle', 'text-emerald-500'],
        'warning' => ['bg-amber-50 text-amber-800 ring-amber-200/70', 'alert-triangle', 'text-amber-500'],
        'danger' => ['bg-rose-50 text-rose-800 ring-rose-200/70', 'x-circle', 'text-rose-500'],
        'brand' => ['bg-brand-50 text-brand-800 ring-brand-200/70', 'sparkles', 'text-brand-500'],
    ];

    [$colors, $icon, $iconColor] = $variants[$variant] ?? $variants['info'];
@endphp

<div
    @if ($dismissible) x-data="{ visible: true }" x-show="visible" x-transition.opacity @endif
    role="alert"
    {{ $attributes->class(['flex gap-3 rounded-xl p-4 text-sm ring-1 ring-inset', $colors]) }}
>
    <x-admin.icon :name="$icon" @class(['mt-px size-[1.125rem]', $iconColor]) />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div @class(['opacity-90', 'mt-0.5' => $title])>{{ $slot }}</div>
    </div>

    @if ($dismissible)
        <button type="button" x-on:click="visible = false" class="-m-1 h-fit rounded-md p-1 opacity-60 transition hover:opacity-100">
            <span class="sr-only">{{ __('Dismiss') }}</span>
            <x-admin.icon name="x" class="size-4" />
        </button>
    @endif
</div>
