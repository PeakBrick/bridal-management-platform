{{--
    Previous / next controls for stepping through media inside a modal or drawer, with "N of M" and arrow-key support.
    `action` is the Livewire method called with the target id.
    <x-admin.media-navigation action="viewMedia" :previous-id="$previousId" :next-id="$nextId" :position="3" :total="8" />
--}}
@props([
    'action',
    'previousId' => null,
    'nextId' => null,
    'position' => 0,
    'total' => 0,
])

@php
    $goTo = fn (?int $id): string => $id === null ? '' : "\$wire.{$action}({$id})";
@endphp

<div
    {{ $attributes->class(['flex items-center justify-between gap-3']) }}
    x-on:keydown.left.window="if (open && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName)) { {{ $goTo($previousId) }} }"
    x-on:keydown.right.window="if (open && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName)) { {{ $goTo($nextId) }} }"
>
    <x-admin.button variant="secondary" size="sm" icon="chevron-left" :disabled="$previousId === null" x-on:click="{{ $goTo($previousId) }}" wire:loading.attr="disabled" wire:target="{{ $action }}">
        {{ __('Previous') }}
    </x-admin.button>

    <span class="text-xs text-stone-500 tabular-nums">
        <x-admin.spinner wire:loading wire:target="{{ $action }}" class="mr-1 inline size-3" />
        {{ __(':position of :total', ['position' => Number::format($position), 'total' => Number::format($total)]) }}
    </span>

    <x-admin.button variant="secondary" size="sm" icon-trailing="chevron-right" :disabled="$nextId === null" x-on:click="{{ $goTo($nextId) }}" wire:loading.attr="disabled" wire:target="{{ $action }}">
        {{ __('Next') }}
    </x-admin.button>
</div>
