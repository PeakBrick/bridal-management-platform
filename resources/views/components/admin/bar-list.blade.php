{{-- @param list<array{label: string, value: int|float, display?: string}> $items --}}
@props([
    'items' => [],
])

@php
    $largest = max([1, ...array_column($items, 'value')]);
@endphp

<ul {{ $attributes->class(['flex flex-col gap-4']) }}>
    @foreach ($items as $item)
        <li wire:key="bar-{{ $loop->index }}-{{ $item['label'] }}">
            <div class="mb-1.5 flex items-center justify-between gap-3 text-sm">
                <span class="truncate text-stone-600">{{ $item['label'] }}</span>
                <span class="font-semibold text-stone-900 tabular-nums">{{ $item['display'] ?? \Illuminate\Support\Number::format($item['value']) }}</span>
            </div>
            <x-admin.progress :value="$item['value']" :max="$largest" />
        </li>
    @endforeach
</ul>
