@props([
    'href',
    'icon',
    'active' => false,
    'badge' => null,
])

<a
    href="{{ $href }}"
    wire:navigate
    @if ($active) aria-current="page" @endif
    {{ $attributes->class([
        'group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
        'bg-brand-500 text-white shadow-sm shadow-brand-500/30' => $active,
        'text-stone-600 hover:bg-white hover:text-stone-900 hover:shadow-xs' => ! $active,
    ]) }}
>
    <x-admin.icon :name="$icon" @class(['size-[1.125rem]', 'text-stone-400 group-hover:text-brand-500' => ! $active]) />
    <span class="flex-1 truncate">{{ $slot }}</span>

    @if ($badge)
        <span @class([
            'rounded-full px-2 py-0.5 text-[0.6875rem] font-semibold tabular-nums',
            'bg-white/20 text-white' => $active,
            'bg-brand-100 text-brand-700' => ! $active,
        ])>{{ $badge }}</span>
    @endif
</a>
