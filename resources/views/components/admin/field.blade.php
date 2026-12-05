{{-- Wraps a form control with a label, hint and the validation message for `name`. --}}
@props([
    'label' => null,
    'for' => null,
    'name' => null,
    'hint' => null,
    'required' => false,
])

<div {{ $attributes->class(['flex flex-col gap-1.5']) }}>
    @if ($label)
        <label @if ($for) for="{{ $for }}" @endif class="text-sm font-medium text-stone-700">
            {{ $label }}
            @if ($required) <span class="text-rose-500">*</span> @endif
        </label>
    @endif

    {{ $slot }}

    @if ($name && $errors->has($name))
        <p class="flex items-center gap-1 text-xs font-medium text-rose-600">
            <x-admin.icon name="alert-triangle" class="size-3.5" />
            {{ $errors->first($name) }}
        </p>
    @elseif ($hint)
        <p class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
</div>
