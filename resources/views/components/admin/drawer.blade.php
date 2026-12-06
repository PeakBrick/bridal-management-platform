{{-- Slide-over panel from the right. Uses the same `open-modal` / `close-modal` events as the modal. --}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'maxWidth' => 'md',
])

@php
    $widths = ['md' => 'max-w-md', 'lg' => 'max-w-lg', 'xl' => 'max-w-xl', '2xl' => 'max-w-2xl'];
@endphp

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail.name === @js($name)) open = true"
    x-on:close-modal.window="if ($event.detail.name === @js($name)) open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50"
    role="dialog"
    aria-modal="true"
    {{ $attributes }}
>
    <div x-show="open" x-transition.opacity.duration.200ms x-on:click="open = false" class="fixed inset-0 bg-stone-950/30 backdrop-blur-[2px]"></div>

    <div
        x-show="open"
        x-trap.noscroll.inert="open"
        x-transition:enter="transform transition duration-300 ease-out"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transform transition duration-200 ease-in"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        @class([
            'fixed inset-y-0 right-0 flex w-full flex-col bg-white shadow-2xl ring-1 ring-stone-900/5 sm:rounded-l-2xl',
            $widths[$maxWidth] ?? $widths['md'],
        ])
    >
        <header class="flex items-start justify-between gap-4 border-b border-stone-100 px-6 py-5">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-lg font-semibold break-words text-stone-900">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-1 text-sm text-stone-500">{{ $description }}</p>
                @endif
            </div>

            <button type="button" x-on:click="open = false" class="-m-1.5 rounded-lg p-1.5 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700">
                <span class="sr-only">{{ __('Close') }}</span>
                <x-admin.icon name="x" />
            </button>
        </header>

        <div class="flex-1 overflow-y-auto px-6 py-5 scrollbar-thin">{{ $slot }}</div>

        @isset($footer)
            <footer class="flex justify-end gap-2 border-t border-stone-100 px-6 py-4">{{ $footer }}</footer>
        @endisset
    </div>
</div>
