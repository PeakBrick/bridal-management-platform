@php
    $name = $attributes->get('name') ?? $attributes->whereStartsWith('wire:model')->first();
    $hasError = $name && $errors->has($name);
@endphp

<textarea
    {{ $attributes->merge(['rows' => 4])->class([
        'block w-full resize-y rounded-xl border-0 bg-white px-3 py-2.5 text-sm text-stone-900 shadow-xs ring-1 transition outline-none ring-inset',
        'placeholder:text-stone-400 focus:ring-2',
        'ring-rose-300 focus:ring-rose-500' => $hasError,
        'ring-stone-200 focus:ring-brand-400' => ! $hasError,
    ]) }}
>{{ $slot }}</textarea>
