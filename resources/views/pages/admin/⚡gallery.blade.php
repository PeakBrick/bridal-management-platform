<?php

use App\Enums\MediaType;
use App\Models\Media;
use App\Services\MediaUploader;
use App\View\Components\Admin\MediaOwners;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Gallery')] class extends Component {
    use WithFileUploads;
    use WithPagination;

    public const int MAX_DESCRIPTION_LENGTH = 1000;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $usage = '';

    public ?int $previewingMediaId = null;

    public string $description = '';

    /**
     * @var array<int, UploadedFile>
     */
    public array $uploads = [];

    public bool $showUploader = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'usage'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Media>
     */
    #[Computed]
    public function media(): LengthAwarePaginator
    {
        return $this->filteredMediaQuery()
            ->with('attachments.attachable')
            ->latest()
            ->latest('id')
            ->paginate(24);
    }

    /**
     * The library filtered by the type, search and usage controls.
     *
     * @return Builder<Media>
     */
    private function filteredMediaQuery(): Builder
    {
        return Media::query()
            ->when(MediaType::tryFrom($this->type), fn ($query, MediaType $type) => $query->where('type', $type))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('original_name', 'like', "%{$this->search}%")
                ->orWhere('description', 'like', "%{$this->search}%")))
            ->when($this->usage === 'attached', fn ($query) => $query->has('attachments'))
            ->when($this->usage === 'unattached', fn ($query) => $query->doesntHave('attachments'));
    }

    /**
     * Item counts per media type and the total storage used, across the whole library.
     *
     * @return array{counts: array<string, int>, totalSize: int}
     */
    #[Computed]
    public function summary(): array
    {
        $rows = Media::query()
            ->selectRaw('type, count(*) as aggregate_count, sum(size) as aggregate_size')
            ->groupBy('type')
            ->get();

        return [
            'counts' => $rows->mapWithKeys(fn (Media $row): array => [$row->type->value => (int) $row->getAttribute('aggregate_count')])->all(),
            'totalSize' => (int) $rows->sum(fn (Media $row): int => (int) $row->getAttribute('aggregate_size')),
        ];
    }

    #[Computed]
    public function previewMedia(): ?Media
    {
        return $this->previewingMediaId
            ? Media::query()->with(['creator', 'attachments.attachable'])->find($this->previewingMediaId)
            : null;
    }

    /**
     * Store freshly selected files in the library, unattached, as soon as Livewire has received them.
     */
    public function updatedUploads(): void
    {
        $mediaUploader = app(MediaUploader::class);

        $this->validate($mediaUploader->rules('uploads', allowDocuments: true), $mediaUploader->messages('uploads', allowDocuments: true));

        DB::transaction(function () use ($mediaUploader): void {
            foreach ($this->uploads as $upload) {
                $mediaUploader->store($upload, 'media/library', auth()->id());
            }
        });

        $count = count($this->uploads);

        $this->reset('uploads', 'type', 'usage', 'search');
        $this->resetPage();
        unset($this->media, $this->summary);

        $this->dispatch('toast', message: trans_choice('{1} :count file added to the gallery.|[2,*] :count files added to the gallery.', $count, ['count' => $count]), variant: 'success');
    }

    public function preview(int $mediaId): void
    {
        $media = Media::query()->findOrFail($mediaId);

        $this->previewingMediaId = $media->id;
        $this->description = $media->description ?? '';
        $this->resetValidation('description');
        unset($this->previewMedia);

        $this->dispatch('open-modal', name: 'media-preview');
    }

    public function saveDescription(): void
    {
        $validated = $this->validate([
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
        ]);

        $media = Media::query()->findOrFail($this->previewingMediaId);
        $media->update(['description' => trim((string) $validated['description']) ?: null]);

        $this->description = $media->description ?? '';
        unset($this->media, $this->previewMedia);

        $this->dispatch('toast', message: __('Description saved.'), variant: 'success');
    }

    /**
     * Delete media everywhere it is used, removing the stored file once the database change commits.
     */
    public function delete(int $mediaId): void
    {
        $media = Media::query()->findOrFail($mediaId);

        DB::transaction(function () use ($media): void {
            $media->attachments()->delete();
            $media->delete();

            DB::afterCommit(fn () => Storage::disk($media->disk)->delete($media->path));
        });

        if ($this->previewingMediaId === $media->id) {
            $this->previewingMediaId = null;
            $this->dispatch('close-modal', name: 'media-preview');
        }

        unset($this->media, $this->summary);

        $this->dispatch('toast', message: __(':name deleted.', ['name' => $media->original_name]), variant: 'success');
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Gallery')" :description="__('Every photo, video and file uploaded across the business.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Gallery') => null]" />
        </x-slot:breadcrumbs>

        <p class="text-sm text-stone-500">
            {{ trans_choice('{0} No images|{1} :count image|[2,*] :count images', $this->summary['counts']['image'] ?? 0, ['count' => Number::format($this->summary['counts']['image'] ?? 0)]) }}
            · {{ trans_choice('{0} no videos|{1} :count video|[2,*] :count videos', $this->summary['counts']['video'] ?? 0, ['count' => Number::format($this->summary['counts']['video'] ?? 0)]) }}
            · {{ trans_choice('{0} no documents|{1} :count document|[2,*] :count documents', $this->summary['counts']['document'] ?? 0, ['count' => Number::format($this->summary['counts']['document'] ?? 0)]) }}
            · {{ Number::fileSize($this->summary['totalSize']) }}
        </p>
        <x-admin.button :icon="$showUploader ? 'x' : 'plus'" :variant="$showUploader ? 'secondary' : 'primary'" wire:click="$toggle('showUploader')">{{ $showUploader ? __('Done') : __('Add media') }}</x-admin.button>
    </x-admin.page-header>

    @if ($showUploader || $this->summary['counts'] === [])
        <x-admin.card>
            <x-admin.media-dropzone id="gallery-media-input" wire:model="uploads" compact documents />
        </x-admin.card>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <x-admin.segmented wire:model.live="type" :options="['' => __('All')] + MediaType::options()" />
        <div class="w-full sm:ml-auto sm:max-w-xs">
            <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search name or description…')" :aria-label="__('Search media')" />
        </div>
        <div class="w-full sm:w-48">
            <x-admin.select wire:model.live="usage" :options="['attached' => __('In use'), 'unattached' => __('Not in use')]" :placeholder="__('Any usage')" :aria-label="__('Filter by usage')" />
        </div>
    </div>

    <div wire:loading.class="opacity-60" wire:target="search, type, usage, gotoPage, nextPage, previousPage, delete" class="transition-opacity">
        @if ($this->media->isEmpty())
            <x-admin.card>
                <x-admin.empty-state icon="image" :title="__('No media found')" :description="__('Upload photos, videos and documents here, or add them from the pages that use them.')" />
            </x-admin.card>
        @else
            <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                @foreach ($this->media as $mediaItem)
                    @php
                        $owners = MediaOwners::ownersOf($mediaItem);
                        $firstOwner = $owners->first();
                        $firstOwnerUrl = $firstOwner ? MediaOwners::urlFor($firstOwner) : null;
                    @endphp

                    <li wire:key="media-{{ $mediaItem->id }}" class="group flex flex-col overflow-hidden rounded-xl bg-white shadow-xs ring-1 ring-stone-200/60 transition hover:shadow-md">
                        <button type="button" wire:click="preview({{ $mediaItem->id }})" class="relative block aspect-square w-full overflow-hidden bg-stone-100" aria-label="{{ __('Preview :name', ['name' => $mediaItem->original_name]) }}">
                            @if ($mediaItem->type === MediaType::Image)
                                <img src="{{ $mediaItem->url }}" alt="{{ $mediaItem->description ?? $mediaItem->original_name }}" loading="lazy" class="size-full object-cover transition group-hover:scale-[1.03]" />
                            @elseif ($mediaItem->type === MediaType::Video)
                                <video src="{{ $mediaItem->url }}#t=0.1" preload="metadata" muted playsinline class="size-full bg-stone-900 object-cover"></video>
                                <span class="absolute inset-0 grid place-items-center">
                                    <span class="grid size-10 place-items-center rounded-full bg-white/90 text-stone-900 shadow-sm">
                                        <x-admin.icon name="play" class="ml-0.5 size-4" />
                                    </span>
                                </span>
                            @else
                                <span class="flex size-full flex-col items-center justify-center gap-2 bg-linear-to-br from-stone-50 to-stone-100 text-stone-400 transition group-hover:text-brand-500">
                                    <x-admin.icon name="file-text" class="size-10" />
                                    <span class="rounded-md bg-white px-1.5 py-0.5 text-[0.625rem] font-semibold tracking-wider text-stone-600 uppercase ring-1 ring-stone-200">{{ pathinfo($mediaItem->original_name, PATHINFO_EXTENSION) ?: __('File') }}</span>
                                </span>
                            @endif
                        </button>

                        <div class="flex flex-1 flex-col gap-0.5 px-3 py-2.5">
                            <p class="truncate text-xs font-medium text-stone-800" title="{{ $mediaItem->original_name }}">{{ $mediaItem->original_name }}</p>
                            @if ($mediaItem->description)
                                <p class="line-clamp-2 text-[0.6875rem] text-stone-600" title="{{ $mediaItem->description }}">{{ $mediaItem->description }}</p>
                            @endif
                            <p class="text-[0.6875rem] text-stone-500">{{ Number::fileSize($mediaItem->size) }} · {{ $mediaItem->created_at->format('j M Y') }}</p>
                            @if ($firstOwner)
                                <p class="mt-1 truncate text-[0.6875rem] font-medium">
                                    @if ($firstOwnerUrl)
                                        <a href="{{ $firstOwnerUrl }}" wire:navigate class="text-brand-600 hover:underline">{{ MediaOwners::labelFor($firstOwner) }}</a>
                                    @else
                                        <span class="text-stone-700">{{ MediaOwners::labelFor($firstOwner) }}</span>
                                    @endif
                                    @if ($owners->count() > 1)
                                        <span class="text-stone-500">{{ __('+:count more', ['count' => $owners->count() - 1]) }}</span>
                                    @endif
                                </p>
                            @else
                                <p class="mt-1 text-[0.6875rem] text-stone-400">{{ __('Not in use') }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4">{{ $this->media->links() }}</div>
        @endif
    </div>

    <x-admin.drawer name="media-preview" :title="$this->previewMedia?->original_name ?? __('Preview')" :description="$this->previewMedia ? $this->previewMedia->type->label().' · '.Number::fileSize($this->previewMedia->size) : null" max-width="xl">
        @if ($previewMedia = $this->previewMedia)
            <div class="flex flex-col gap-5">
                <div class="overflow-hidden rounded-xl bg-stone-100">
                    @if ($previewMedia->type === MediaType::Image)
                        <img src="{{ $previewMedia->url }}" alt="{{ $previewMedia->description ?? $previewMedia->original_name }}" class="mx-auto max-h-[60vh] w-auto object-contain" />
                    @elseif ($previewMedia->type === MediaType::Video)
                        <video wire:key="preview-video-{{ $previewMedia->id }}" x-init="$watch('open', (isOpen) => isOpen || $el.pause())" src="{{ $previewMedia->url }}" controls playsinline class="mx-auto max-h-[60vh] w-full bg-stone-900"></video>
                    @elseif ($previewMedia->mime_type === 'application/pdf')
                        <iframe wire:key="preview-pdf-{{ $previewMedia->id }}" src="{{ $previewMedia->url }}" title="{{ $previewMedia->original_name }}" class="h-[60vh] w-full bg-white"></iframe>
                    @else
                        <div class="flex h-48 flex-col items-center justify-center gap-3 text-stone-400">
                            <x-admin.icon name="file-text" class="size-12" />
                            <p class="text-sm text-stone-500">{{ __('No preview for this file type. Open or download it to view.') }}</p>
                        </div>
                    @endif
                </div>

                <form wire:submit="saveDescription" class="flex flex-col gap-2">
                    <x-admin.field :label="__('Description')" for="media-description" name="description" :hint="__('What it shows or what it is for, e.g. \'Back view, cathedral train\'. Also used when searching.')">
                        <x-admin.textarea id="media-description" wire:model="description" rows="2" maxlength="{{ $this::MAX_DESCRIPTION_LENGTH }}" :placeholder="__('Add a description…')" />
                    </x-admin.field>
                    <div class="flex items-center justify-end gap-3">
                        <span wire:dirty wire:target="description" class="text-xs text-amber-600">{{ __('Unsaved changes') }}</span>
                        <x-admin.button type="submit" size="sm" variant="soft" x-bind:disabled="! $wire.$dirty('description')">
                            <x-admin.spinner wire:loading wire:target="saveDescription" class="size-3.5" />
                            {{ __('Save description') }}
                        </x-admin.button>
                    </div>
                </form>

                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-stone-500">{{ __('File type') }}</dt>
                        <dd class="break-all text-stone-900">{{ $previewMedia->mime_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-stone-500">{{ __('Uploaded') }}</dt>
                        <dd class="text-stone-900">{{ $previewMedia->created_at->format('j M Y, H:i') }} · {{ $previewMedia->creator?->full_name ?? __('Unknown') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-stone-500">{{ __('Used on') }}</dt>
                        <dd><x-admin.media-owners :media="$previewMedia" /></dd>
                    </div>
                </dl>
            </div>
        @endif

        <x-slot:footer>
            @if ($previewMedia = $this->previewMedia)
                <x-admin.button variant="ghost-danger" icon="trash" class="mr-auto" wire:click="delete({{ $previewMedia->id }})" wire:confirm="{{ $previewMedia->attachments->isNotEmpty() ? __('Delete :name? It will also be removed from everywhere it is used.', ['name' => $previewMedia->original_name]) : __('Delete :name?', ['name' => $previewMedia->original_name]) }}">{{ __('Delete') }}</x-admin.button>
                @if ($previewMedia->type === MediaType::Document)
                    <x-admin.button variant="secondary" icon="arrow-up-right" :href="$previewMedia->url" target="_blank" rel="noopener">{{ __('Open') }}</x-admin.button>
                @endif
                <x-admin.button variant="secondary" icon="download" :href="$previewMedia->url" download="{{ $previewMedia->original_name }}">{{ __('Download') }}</x-admin.button>
            @endif
        </x-slot:footer>
    </x-admin.drawer>
</div>
