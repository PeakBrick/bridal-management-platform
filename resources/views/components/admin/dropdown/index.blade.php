@props([
    'position' => 'bottom-end',
    'width' => 'w-52',
])

<div x-data="{ open: false }" x-on:keydown.escape.prevent.stop="open = false; ($refs.trigger.firstElementChild ?? $refs.trigger).focus()" {{ $attributes->class(['relative']) }}>
    <div x-ref="trigger" x-on:click="open = ! open" class="contents">
        {{ $trigger }}
    </div>

    <div
        x-show="open"
        x-cloak
        x-anchor.{{ $position }}.offset.6="$refs.trigger.firstElementChild ?? $refs.trigger"
        x-on:click.outside="open = false"
        x-on:click="if ($event.target.closest('[data-dropdown-item]')) open = false"
        x-transition:enter="transition duration-100 ease-out"
        x-transition:enter-start="scale-95 opacity-0"
        x-transition:enter-end="scale-100 opacity-100"
        x-transition:leave="transition duration-75 ease-in"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        role="menu"
        @class(['z-40 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-stone-900/8', $width])
    >
        {{ $slot }}
    </div>
</div>
