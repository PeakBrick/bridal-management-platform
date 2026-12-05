{{-- Column heading. Pass `sortable` with the current `direction` (asc, desc or null) and a `wire:click` to sort. --}}
@props([
    'sortable' => false,
    'direction' => null,
    'align' => 'left',
])

<th
    scope="col"
    @if ($direction) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
    @class([
        'px-5 py-3 text-xs font-medium tracking-wide whitespace-nowrap text-stone-500 uppercase first:pl-5',
        'text-right' => $align === 'right',
        'text-center' => $align === 'center',
    ])
>
    @if ($sortable)
        <button type="button" {{ $attributes->class(['group inline-flex items-center gap-1 uppercase transition hover:text-stone-900']) }}>
            {{ $slot }}
            <x-admin.icon
                :name="match ($direction) { 'asc' => 'chevron-up', 'desc' => 'chevron-down', default => 'chevrons-up-down' }"
                @class(['size-3.5', 'text-brand-600' => $direction, 'opacity-0 group-hover:opacity-60' => ! $direction])
            />
        </button>
    @else
        <span {{ $attributes }}>{{ $slot }}</span>
    @endif
</th>
