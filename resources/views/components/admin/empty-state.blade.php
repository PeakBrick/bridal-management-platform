@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->class(['flex flex-col items-center justify-center px-6 py-14 text-center']) }}>
    <span class="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-500 ring-1 ring-brand-100">
        <x-admin.icon :name="$icon" class="size-6" />
    </span>

    <h3 class="mt-4 text-sm font-semibold text-stone-900">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-stone-500">{{ $description }}</p>
    @endif

    @if ($slot->isNotEmpty())
        <div class="mt-5 flex items-center gap-2">{{ $slot }}</div>
    @endif
</div>
