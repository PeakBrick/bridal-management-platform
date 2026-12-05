@props([
    'name',
    'size' => 'md',
])

@php
    $initials = \Illuminate\Support\Str::of($name)
        ->explode(' ')
        ->filter()
        ->take(2)
        ->map(fn (string $word): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($word, 0, 1)))
        ->implode('');

    $palettes = [
        'bg-brand-100 text-brand-700',
        'bg-rose-100 text-rose-700',
        'bg-amber-100 text-amber-800',
        'bg-emerald-100 text-emerald-700',
        'bg-sky-100 text-sky-700',
        'bg-violet-100 text-violet-700',
    ];

    $sizes = [
        'xs' => 'size-6 text-[0.625rem]',
        'sm' => 'size-8 text-xs',
        'md' => 'size-10 text-sm',
        'lg' => 'size-12 text-base',
    ];
@endphp

<span
    title="{{ $name }}"
    {{ $attributes->class([
        'inline-grid shrink-0 place-items-center rounded-full font-semibold ring-2 ring-white select-none',
        $sizes[$size] ?? $sizes['md'],
        $palettes[crc32($name) % count($palettes)],
    ]) }}
>{{ $initials ?: '?' }}</span>
