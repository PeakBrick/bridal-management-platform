@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'iconTrailing' => null,
    'href' => null,
    'type' => 'button',
    'square' => false,
])

@php
    $variants = [
        'primary' => 'bg-brand-500 text-white shadow-sm shadow-brand-500/25 hover:bg-brand-600 focus-visible:outline-brand-500',
        'secondary' => 'bg-white text-stone-700 ring-1 ring-stone-200 shadow-xs hover:bg-stone-50 hover:text-stone-900 focus-visible:outline-stone-400',
        'soft' => 'bg-brand-50 text-brand-700 hover:bg-brand-100 focus-visible:outline-brand-400',
        'ghost' => 'text-stone-600 hover:bg-stone-100 hover:text-stone-900 focus-visible:outline-stone-400',
        'ghost-danger' => 'text-rose-600 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-rose-500',
        'danger' => 'bg-rose-600 text-white shadow-sm shadow-rose-600/25 hover:bg-rose-700 focus-visible:outline-rose-600',
    ];

    $sizes = $square
        ? ['sm' => 'size-8', 'md' => 'size-10', 'lg' => 'size-11']
        : ['sm' => 'h-8 px-3 text-xs gap-1.5', 'md' => 'h-10 px-4 text-sm gap-2', 'lg' => 'h-11 px-5 text-sm gap-2'];

    $iconSize = $size === 'sm' ? 'size-4' : 'size-[1.125rem]';

    $classes = [
        'inline-flex shrink-0 items-center justify-center rounded-xl font-medium whitespace-nowrap transition',
        'focus-visible:outline-2 focus-visible:outline-offset-2',
        'disabled:pointer-events-none disabled:opacity-50 data-loading:pointer-events-none data-loading:opacity-60',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon) <x-admin.icon :name="$icon" :class="$iconSize" /> @endif
        {{ $slot }}
        @if ($iconTrailing) <x-admin.icon :name="$iconTrailing" :class="$iconSize" /> @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon) <x-admin.icon :name="$icon" :class="$iconSize" /> @endif
        {{ $slot }}
        @if ($iconTrailing) <x-admin.icon :name="$iconTrailing" :class="$iconSize" /> @endif
    </button>
@endif
