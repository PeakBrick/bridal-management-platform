@props([
    'options' => [],
    'placeholder' => null,
])

@php
    $name = $attributes->get('name') ?? $attributes->whereStartsWith('wire:model')->first();
    $hasError = $name && $errors->has($name);
@endphp

<div class="relative flex items-center">
    <select
        {{ $attributes->class([
            'block h-10 w-full appearance-none rounded-xl border-0 bg-white pr-9 pl-3 text-sm text-stone-900 shadow-xs ring-1 transition outline-none ring-inset',
            'focus:ring-2 disabled:cursor-not-allowed disabled:bg-stone-50',
            'ring-rose-300 focus:ring-rose-500' => $hasError,
            'ring-stone-200 focus:ring-brand-400' => ! $hasError,
        ]) }}
        @if ($hasError) aria-invalid="true" @endif
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
        @endforeach

        {{ $slot }}
    </select>

    <x-admin.icon name="chevrons-up-down" class="pointer-events-none absolute right-3 size-4 text-stone-400" />
</div>
