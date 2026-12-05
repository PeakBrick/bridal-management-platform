@props([
    'title' => null,
    'description' => null,
    'padding' => true,
])

<section {{ $attributes->class(['flex flex-col rounded-2xl bg-white shadow-xs ring-1 ring-stone-200/60']) }}>
    @if ($title || isset($actions))
        <header class="flex items-start justify-between gap-4 px-5 pt-5">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-base font-semibold text-stone-900">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-0.5 text-sm text-stone-500">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div @class(['flex-1', 'p-5' => $padding, 'pt-4' => $padding && ($title || isset($actions))])>
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="border-t border-stone-100 px-5 py-3.5">{{ $footer }}</footer>
    @endisset
</section>
