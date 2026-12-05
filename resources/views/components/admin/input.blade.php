@props([
    'icon' => null,
    'prefix' => null,
])

@php
    $name = $attributes->get('name') ?? $attributes->whereStartsWith('wire:model')->first();
    $hasError = $name && $errors->has($name);
@endphp

<div class="relative flex items-center">
    @if ($icon)
        <x-admin.icon :name="$icon" class="pointer-events-none absolute left-3 size-[1.125rem] text-stone-400" />
    @elseif ($prefix)
        <span class="pointer-events-none absolute left-3 text-sm text-stone-400">{{ $prefix }}</span>
    @endif

    <input
        {{ $attributes->merge(['type' => 'text'])->class([
            'block h-10 w-full rounded-xl border-0 bg-white px-3 text-sm text-stone-900 shadow-xs ring-1 transition outline-none ring-inset',
            'placeholder:text-stone-400 focus:ring-2 disabled:cursor-not-allowed disabled:bg-stone-50 disabled:text-stone-500',
            'pl-10' => $icon,
            'pl-8' => ! $icon && $prefix && mb_strlen($prefix) === 1,
            'pl-14' => ! $icon && $prefix && mb_strlen($prefix) > 1,
            'ring-rose-300 focus:ring-rose-500' => $hasError,
            'ring-stone-200 focus:ring-brand-400' => ! $hasError,
        ]) }}
        @if ($hasError) aria-invalid="true" @endif
    />
</div>
