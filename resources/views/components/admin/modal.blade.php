{{--
    Centered dialog. Open it from Alpine with `$dispatch('open-modal', { name: 'x' })`
    or from Livewire with `$this->dispatch('open-modal', name: 'x')`; close it the same way with `close-modal`.
--}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'maxWidth' => 'lg',
])

@php
    $widths = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-xl', '2xl' => 'sm:max-w-2xl'];
@endphp

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail.name === @js($name)) open = true"
    x-on:close-modal.window="if ($event.detail.name === @js($name)) open = false"
    x-on:keydown.escape.document="if (open) { open = false; $event.stopPropagation() }"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-label="{{ $title }}" @endif
    {{ $attributes }}
>
    <div
        x-show="open"
        x-transition.opacity.duration.200ms
        x-on:click="open = false"
        class="fixed inset-0 bg-stone-950/40 backdrop-blur-[2px]"
    ></div>

    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center sm:p-6">
        <div
            x-show="open"
            x-trap.noscroll.inert="open"
            x-transition:enter="duration-200 ease-out"
            x-transition:enter-start="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-95"
            x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
            x-transition:leave="duration-150 ease-in"
            x-transition:leave-start="opacity-100 sm:scale-100"
            x-transition:leave-end="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-95"
            @class(['relative w-full rounded-2xl bg-white shadow-xl ring-1 ring-stone-900/5', $widths[$maxWidth] ?? $widths['lg']])
        >
            @if ($title)
                <header class="flex items-start justify-between gap-4 px-6 pt-6">
                    <div>
                        <h2 class="text-lg font-semibold text-stone-900">{{ $title }}</h2>
                        @if ($description)
                            <p class="mt-1 text-sm text-stone-500">{{ $description }}</p>
                        @endif
                    </div>

                    <button type="button" x-on:click="open = false" class="-m-1.5 rounded-lg p-1.5 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700">
                        <span class="sr-only">{{ __('Close') }}</span>
                        <x-admin.icon name="x" />
                    </button>
                </header>
            @endif

            <div class="px-6 py-5">{{ $slot }}</div>

            @isset($footer)
                <footer class="flex flex-col-reverse gap-2 rounded-b-2xl border-t border-stone-100 bg-stone-50/60 px-6 py-4 sm:flex-row sm:justify-end">
                    {{ $footer }}
                </footer>
            @endisset
        </div>
    </div>
</div>
