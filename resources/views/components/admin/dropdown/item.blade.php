@props([
    'icon' => null,
    'href' => null,
    'variant' => 'default',
])

@php
    $classes = [
        'flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm transition',
        'text-stone-700 hover:bg-stone-100 hover:text-stone-900' => $variant !== 'danger',
        'text-rose-600 hover:bg-rose-50' => $variant === 'danger',
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" role="menuitem" data-dropdown-item {{ $attributes->class($classes) }}>
        @if ($icon) <x-admin.icon :name="$icon" class="size-4 opacity-70" /> @endif
        {{ $slot }}
    </a>
@else
    <button role="menuitem" data-dropdown-item {{ $attributes->merge(['type' => 'button'])->class($classes) }}>
        @if ($icon) <x-admin.icon :name="$icon" class="size-4 opacity-70" /> @endif
        {{ $slot }}
    </button>
@endif
