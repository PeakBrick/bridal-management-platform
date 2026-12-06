@inject('mediaUploader', \App\Services\MediaUploader::class)
{{--
    Drag-and-drop / click-to-browse uploader for images and videos (and documents with `documents`),
    with progress and validation errors.
    Bind it to a Livewire array property: <x-admin.media-dropzone id="media-input" wire:model="uploads" />
--}}
@props([
    'id',
    'compact' => false,
    'documents' => false,
])

@php
    $property = $attributes->whereStartsWith('wire:model')->first();
@endphp

<div
    {{ $attributes->whereDoesntStartWith('wire:model') }}
    x-data="{ uploading: false, progress: 0, dragging: false }"
    x-on:livewire-upload-start="uploading = true; progress = 0"
    x-on:livewire-upload-progress="progress = $event.detail.progress"
    x-on:livewire-upload-finish="uploading = false"
    x-on:livewire-upload-cancel="uploading = false"
    x-on:livewire-upload-error="uploading = false"
>
    <input
        type="file"
        multiple
        accept="{{ implode(',', $mediaUploader->acceptedMimeTypes($documents)) }}"
        {{ $attributes->whereStartsWith('wire:model') }}
        class="sr-only"
        id="{{ $id }}"
        aria-label="{{ $documents ? __('Choose photos, videos or documents') : __('Choose photos or videos') }}"
    />

    <label
        for="{{ $id }}"
        x-on:dragover.prevent="dragging = true"
        x-on:dragleave.prevent="dragging = false"
        x-on:drop.prevent="dragging = false; $wire.uploadMultiple(@js($property), $event.dataTransfer.files)"
        :class="dragging ? 'border-brand-400 bg-brand-50' : 'border-stone-200 hover:border-brand-300 hover:bg-stone-50'"
        @class([
            'flex cursor-pointer items-center justify-center gap-3 rounded-xl border-2 border-dashed text-center transition',
            'flex-col px-6 py-8' => ! $compact,
            'flex-col px-4 py-5 sm:flex-row sm:text-left' => $compact,
        ])
    >
        <span
            class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-500 ring-1 ring-brand-100">
            <x-admin.icon name="download" class="size-5 rotate-180"/>
        </span>
        <span class="flex flex-col gap-1">
            <span
                class="text-sm font-medium text-stone-800">{{ $documents ? __('Drop photos, videos or documents here, or click to browse') : __('Drop photos or videos here, or click to browse') }}</span>
            <span
                class="text-xs text-stone-500">{{ $mediaUploader->limitsDescription($documents) }}</span>
        </span>
    </label>

    <div x-show="uploading" x-cloak class="mt-4">
        <div class="mb-1 flex justify-between text-xs text-stone-500">
            <span>{{ __('Uploading…') }}</span>
            <span x-text="progress + '%'"></span>
        </div>
        <div class="h-1.5 overflow-hidden rounded-full bg-stone-100">
            <div class="h-full rounded-full bg-brand-500 transition-all" :style="`width: ${progress}%`"></div>
        </div>
    </div>

    <div wire:loading wire:target="{{ $property }}" class="mt-4 flex items-center gap-2 text-sm text-stone-500">
        <x-admin.spinner class="size-4"/> {{ __('Saving…') }}
    </div>

    @error($property)
    <x-admin.alert variant="danger" class="mt-4">{{ $message }}</x-admin.alert>
    @enderror
    @foreach ($errors->get($property.'.*') as $messages)
        <x-admin.alert variant="danger" class="mt-4">{{ $messages[0] }}</x-admin.alert>
        @break
    @endforeach
</div>
