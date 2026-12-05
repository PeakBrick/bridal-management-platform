@props([
    'label' => null,
    'description' => null,
])

<label {{ $attributes->only('class')->class(['inline-flex cursor-pointer items-center justify-between gap-4']) }}>
    @if ($label)
        <span class="text-sm">
            <span class="font-medium text-stone-800">{{ $label }}</span>
            @if ($description)
                <span class="block text-stone-500">{{ $description }}</span>
            @endif
        </span>
    @endif

    <span class="relative inline-flex shrink-0">
        <input type="checkbox" role="switch" class="peer sr-only" {{ $attributes->except('class') }} />
        <span class="h-6 w-11 rounded-full bg-stone-200 transition peer-checked:bg-brand-500 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-500"></span>
        <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow-sm ring-1 ring-stone-900/5 transition peer-checked:translate-x-5"></span>
    </span>
</label>
