{{-- A pill-style radio group. Bind it with `wire:model.live` (Livewire) or `x-model` (Alpine). --}}
@props([
    'options' => [],
    'name' => null,
])

@php
    $groupName = $name ?? 'segmented-'.\Illuminate\Support\Str::random(6);
    $binding = $attributes->whereStartsWith(['wire:model', 'x-model']);
@endphp

<div role="radiogroup" {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model'])->class(['inline-flex items-center gap-1 rounded-xl bg-stone-100 p-1']) }}>
    @foreach ($options as $value => $label)
        <label wire:key="{{ $groupName }}-{{ $value }}" class="relative">
            <input type="radio" name="{{ $groupName }}" value="{{ $value }}" class="peer sr-only" {{ $binding }} />
            <span class="block cursor-pointer rounded-lg px-3 py-1.5 text-xs font-medium text-stone-500 transition select-none hover:text-stone-800 peer-checked:bg-white peer-checked:text-stone-900 peer-checked:shadow-xs peer-focus-visible:outline-2 peer-focus-visible:outline-brand-500">
                {{ $label }}
            </span>
        </label>
    @endforeach
</div>
