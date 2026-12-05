@props([
    'label' => null,
    'description' => null,
])

<label {{ $attributes->only('class')->class(['group inline-flex cursor-pointer items-start gap-3']) }}>
    <input
        type="checkbox"
        class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-stone-300 accent-brand-500" {{ $attributes->except('class') }}
    />

    @if ($label)
        <span class="text-sm">
            <span class="font-medium text-stone-800">{{ $label }}</span>
            @if ($description)
                <span class="block text-stone-500">{{ $description }}</span>
            @endif
        </span>
    @endif
</label>
