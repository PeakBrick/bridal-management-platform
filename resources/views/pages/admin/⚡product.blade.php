<?php

use App\Enums\MediaType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use App\Services\MediaUploader;
use App\View\Components\Admin\MediaOwners;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component {
    use WithFileUploads;
    use WithPagination;

    public Product $product;

    /**
     * @var array<int, UploadedFile>
     */
    public array $uploads = [];

    /**
     * Whether the gallery picker has been opened, so its query only runs once it is needed.
     */
    public bool $libraryLoaded = false;

    public string $librarySearch = '';

    public string $libraryType = '';

    /**
     * Gallery media ids ticked in the "choose from gallery" picker.
     *
     * @var list<string>
     */
    public array $selectedMediaIds = [];

    public ?int $viewingAttachmentId = null;

    public function mount(Product $product): void
    {
        $this->product = $product->load('category');
    }

    public function render(): mixed
    {
        return $this->view()->title($this->product->name);
    }

    /**
     * @return Collection<int, MediaAttachment>
     */
    #[Computed]
    public function attachments(): Collection
    {
        return $this->product->mediaAttachments()->with('media')->get();
    }

    /**
     * Store freshly selected files as soon as Livewire has received them.
     */
    public function updatedUploads(): void
    {
        $mediaUploader = app(MediaUploader::class);

        $this->validate($mediaUploader->rules('uploads'), $mediaUploader->messages('uploads'));

        $nextSortOrder = (int) $this->product->mediaAttachments()->max('sort_order') + 1;

        DB::transaction(function () use ($mediaUploader, $nextSortOrder): void {
            foreach (array_values($this->uploads) as $offset => $upload) {
                $media = $mediaUploader->store($upload, "media/products/{$this->product->id}", auth()->id());

                $this->product->mediaAttachments()->create([
                    'media_id' => $media->id,
                    'sort_order' => $nextSortOrder + $offset,
                ]);
            }
        });

        $count = count($this->uploads);

        $this->reset('uploads');
        unset($this->attachments);

        $this->dispatch('toast', message: trans_choice('{1} :count file added.|[2,*] :count files added.', $count, ['count' => $count]), variant: 'success');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['librarySearch', 'libraryType'], true)) {
            $this->resetPage('libraryPage');
        }
    }

    /**
     * Gallery images and videos that are not yet attached to this product.
     *
     * @return LengthAwarePaginator<int, Media>
     */
    #[Computed]
    public function libraryMedia(): LengthAwarePaginator
    {
        return Media::query()
            ->whereIn('type', [MediaType::Image, MediaType::Video])
            ->whereDoesntHave('attachments', fn ($query) => $query->whereMorphedTo('attachable', $this->product))
            ->when(MediaType::tryFrom($this->libraryType), fn ($query, MediaType $type) => $query->where('type', $type))
            ->when($this->librarySearch !== '', fn ($query) => $query->where('original_name', 'like', "%{$this->librarySearch}%"))
            ->latest()
            ->latest('id')
            ->paginate(12, pageName: 'libraryPage');
    }

    public function openLibrary(): void
    {
        $this->reset('librarySearch', 'libraryType', 'selectedMediaIds');
        $this->resetPage('libraryPage');
        $this->resetValidation('selectedMediaIds');
        $this->libraryLoaded = true;

        $this->dispatch('open-modal', name: 'media-library');
    }

    /**
     * Attach the ticked gallery media to the end of this product's media.
     */
    public function attachSelected(): void
    {
        $validated = $this->validate([
            'selectedMediaIds' => ['required', 'array', 'max:50'],
            'selectedMediaIds.*' => ['integer', Rule::exists('media', 'id')->whereIn('type', [MediaType::Image->value, MediaType::Video->value])],
        ], [
            'selectedMediaIds.required' => __('Select at least one photo or video.'),
        ]);

        $alreadyAttachedIds = $this->product->mediaAttachments()->pluck('media_id')->all();
        $mediaIds = collect($validated['selectedMediaIds'])->map(fn (string $id): int => (int) $id)->unique()->diff($alreadyAttachedIds)->values();
        $nextSortOrder = (int) $this->product->mediaAttachments()->max('sort_order') + 1;

        DB::transaction(function () use ($mediaIds, $nextSortOrder): void {
            $mediaIds->each(fn (int $mediaId, int $offset) => $this->product->mediaAttachments()->create([
                'media_id' => $mediaId,
                'sort_order' => $nextSortOrder + $offset,
            ]));
        });

        $this->reset('selectedMediaIds');
        unset($this->attachments, $this->libraryMedia);

        $this->dispatch('close-modal', name: 'media-library');
        $this->dispatch('toast', message: trans_choice('{0} Those items were already attached.|{1} :count item attached.|[2,*] :count items attached.', $mediaIds->count(), ['count' => $mediaIds->count()]), variant: 'success');
    }

    /**
     * Handle a tile dropped at `$position`, renumbering every attachment so the order stays gapless.
     */
    public function reorderMedia(int $attachmentId, int $position): void
    {
        DB::transaction(function () use ($attachmentId, $position): void {
            $attachment = $this->product->mediaAttachments()->findOrFail($attachmentId);
            $siblings = $this->product->mediaAttachments()->whereKeyNot($attachment->id)->get();

            $siblings->splice(max(0, min($position, $siblings->count())), 0, [$attachment]);

            $siblings->values()->each(function (MediaAttachment $sibling, int $index): void {
                if ($sibling->sort_order !== $index) {
                    $sibling->update(['sort_order' => $index]);
                }
            });
        });

        unset($this->attachments);
    }

    /**
     * Move a piece of media to the front so it becomes the product's cover.
     */
    public function makeCover(int $attachmentId): void
    {
        $this->reorderMedia($attachmentId, 0);

        $this->dispatch('toast', message: __('Cover updated.'), variant: 'success');
    }

    /**
     * Detach media from the product only. The file stays in the gallery, which is the one place media is deleted.
     */
    /**
     * The attachment shown in the read-only details modal.
     */
    #[Computed]
    public function viewingAttachment(): ?MediaAttachment
    {
        return $this->viewingAttachmentId
            ? $this->product->mediaAttachments()->with(['media.creator', 'media.attachments.attachable'])->find($this->viewingAttachmentId)
            : null;
    }

    /**
     * Neighbours of the viewed attachment within this product's media, in display order.
     *
     * @return array{previousId: int|null, nextId: int|null, position: int, total: int}
     */
    #[Computed]
    public function viewingNavigation(): array
    {
        $attachmentIds = $this->attachments->pluck('id')->values();
        $index = $attachmentIds->search($this->viewingAttachmentId, strict: true);

        if ($index === false) {
            return ['previousId' => null, 'nextId' => null, 'position' => 0, 'total' => $attachmentIds->count()];
        }

        return [
            'previousId' => $attachmentIds->get($index - 1),
            'nextId' => $attachmentIds->get($index + 1),
            'position' => $index + 1,
            'total' => $attachmentIds->count(),
        ];
    }

    public function viewMedia(int $attachmentId): void
    {
        $this->viewingAttachmentId = $this->product->mediaAttachments()->findOrFail($attachmentId)->id;
        unset($this->viewingAttachment, $this->viewingNavigation);

        $this->dispatch('open-modal', name: 'media-details');
    }

    public function detachMedia(int $attachmentId): void
    {
        $this->product->mediaAttachments()->findOrFail($attachmentId)->delete();

        if ($this->viewingAttachmentId === $attachmentId) {
            $this->viewingAttachmentId = null;
            $this->dispatch('close-modal', name: 'media-details');
        }

        unset($this->attachments, $this->libraryMedia);

        $this->dispatch('toast', message: __('Removed from this product. It is still in the gallery.'), variant: 'success');
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="$product->name" :description="$product->category->name">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Products') => route('admin.products'), $product->name => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="chevron-left" :href="route('admin.products')" wire:navigate>{{ __('All products') }}</x-admin.button>
        <x-admin.button variant="secondary" icon="image" wire:click="openLibrary">{{ __('Choose from gallery') }}</x-admin.button>
        <x-admin.button icon="plus" x-on:click="document.getElementById('product-media-input').click()">{{ __('Upload media') }}</x-admin.button>
    </x-admin.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-admin.card :title="__('Photos & videos')" :description="__('Drag to reorder. The first item is used as the cover.')" class="lg:col-span-2">
            <div class="p-5">
                <x-admin.media-dropzone id="product-media-input" wire:model="uploads" />

                @if ($this->attachments->isEmpty())
                    <p class="mt-6 text-center text-sm text-stone-500">
                        {{ __('No photos or videos yet.') }}
                        <button type="button" wire:click="openLibrary" class="font-medium text-brand-600 hover:underline">{{ __('Choose from the gallery') }}</button>
                    </p>
                @else
                    <ul wire:sort="reorderMedia" class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3">
                        @foreach ($this->attachments as $attachment)
                            <li
                                wire:key="attachment-{{ $attachment->id }}"
                                wire:sort:item="{{ $attachment->id }}"
                                class="group relative cursor-grab overflow-hidden rounded-xl bg-stone-100 ring-1 ring-stone-200/60 transition hover:ring-brand-200 active:cursor-grabbing"
                            >
                                @if ($attachment->media->type === MediaType::Video)
                                    <video wire:sort:ignore src="{{ $attachment->media->url }}" controls preload="metadata" playsinline class="aspect-square w-full bg-stone-900 object-cover"></video>
                                @else
                                    <button type="button" wire:click="viewMedia({{ $attachment->id }})" draggable="false" class="block w-full cursor-zoom-in" aria-label="{{ __('View details for :name', ['name' => $attachment->media->original_name]) }}">
                                        <img src="{{ $attachment->media->url }}" alt="{{ $attachment->media->description ?? $attachment->media->original_name }}" loading="lazy" draggable="false" class="aspect-square w-full object-cover transition group-hover:scale-[1.02]" />
                                    </button>
                                @endif

                                <div class="pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between p-2">
                                    @if ($loop->first)
                                        <x-admin.badge variant="brand">{{ __('Cover') }}</x-admin.badge>
                                    @elseif ($attachment->media->type === MediaType::Video)
                                        <x-admin.badge variant="neutral">{{ __('Video') }}</x-admin.badge>
                                    @else
                                        <span></span>
                                    @endif

                                    <div wire:sort:ignore class="pointer-events-auto rounded-lg bg-white/90 shadow-sm backdrop-blur">
                                        <x-admin.dropdown>
                                            <x-slot:trigger>
                                                <x-admin.button variant="ghost" size="sm" square icon="ellipsis" :aria-label="__('Actions for :name', ['name' => $attachment->media->original_name])" />
                                            </x-slot:trigger>

                                            <x-admin.dropdown.item icon="info" wire:click="viewMedia({{ $attachment->id }})">{{ __('View details') }}</x-admin.dropdown.item>
                                            @unless ($loop->first)
                                                <x-admin.dropdown.item icon="sparkles" wire:click="makeCover({{ $attachment->id }})">{{ __('Make cover') }}</x-admin.dropdown.item>
                                            @endunless
                                            <x-admin.dropdown.item icon="download" :href="$attachment->media->url" download="{{ $attachment->media->original_name }}">{{ __('Download') }}</x-admin.dropdown.item>
                                            <x-admin.dropdown.separator />
                                            <x-admin.dropdown.item icon="x" variant="danger" wire:click="detachMedia({{ $attachment->id }})" wire:confirm="{{ __('Remove :name from this product? It will stay in the gallery.', ['name' => $attachment->media->original_name]) }}">{{ __('Remove from product') }}</x-admin.dropdown.item>
                                        </x-admin.dropdown>
                                    </div>
                                </div>

                                <p class="flex items-center gap-1.5 px-3 py-2 text-xs text-stone-500" title="{{ $attachment->media->original_name }}">
                                    <x-admin.icon name="grip-vertical" class="size-3.5 shrink-0 text-stone-400" />
                                    <span class="truncate">{{ $attachment->media->original_name }} · {{ Number::fileSize($attachment->media->size) }}</span>
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </x-admin.card>

        <x-admin.card :title="__('Details')" class="self-start">
            <dl class="divide-y divide-stone-100 px-5 pt-2 pb-3 text-sm">
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Category') }}</dt>
                    <dd class="font-medium text-stone-900">{{ $product->category->name }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Status') }}</dt>
                    <dd><x-admin.badge :variant="$product->status->color()">{{ $product->status->label() }}</x-admin.badge></dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Location') }}</dt>
                    <dd><x-admin.badge :variant="$product->current_location->color()" dot>{{ $product->current_location->label() }}</x-admin.badge></dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Quantity') }}</dt>
                    <dd class="font-medium text-stone-900 tabular-nums">{{ Number::format($product->quantity) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Rent price') }}</dt>
                    <dd class="font-semibold text-stone-900 tabular-nums">{{ $product->suggested_rent_amount !== null ? Number::currency($product->suggested_rent_amount) : '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Times rented') }}</dt>
                    <dd class="font-medium text-stone-900 tabular-nums">{{ Number::format($product->rent_count) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-stone-500">{{ __('Added') }}</dt>
                    <dd class="text-stone-900">{{ $product->created_at->format('j M Y') }}</dd>
                </div>
            </dl>
        </x-admin.card>
    </div>

    <x-admin.modal name="media-library" :title="__('Choose from gallery')" :description="__('Pick photos and videos already in the gallery to show on this product.')" max-width="2xl">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-admin.segmented wire:model.live="libraryType" :options="['' => __('All'), MediaType::Image->value => __('Images'), MediaType::Video->value => __('Videos')]" />
                <div class="w-full sm:ml-auto sm:max-w-60">
                    <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="librarySearch" :placeholder="__('Search by file name…')" :aria-label="__('Search gallery')" />
                </div>
            </div>

            <div wire:loading.class="opacity-60" wire:target="librarySearch, libraryType, gotoPage, nextPage, previousPage" class="transition-opacity">
                @if (! $libraryLoaded)
                    <div class="flex justify-center py-14"><x-admin.spinner class="size-5 text-stone-400" /></div>
                @elseif ($this->libraryMedia->isEmpty())
                    <x-admin.empty-state icon="image" :title="__('Nothing to add')" :description="$librarySearch !== '' || $libraryType !== '' ? __('No gallery items match these filters.') : __('Every photo and video in the gallery is already on this product.')" />
                @else
                    <ul class="grid grid-cols-3 gap-3 sm:grid-cols-4">
                        @foreach ($this->libraryMedia as $libraryItem)
                            <li wire:key="library-media-{{ $libraryItem->id }}">
                                <label class="group relative block cursor-pointer overflow-hidden rounded-xl bg-stone-100 ring-1 ring-stone-200/60 transition has-checked:ring-2 has-checked:ring-brand-500">
                                    <input type="checkbox" value="{{ $libraryItem->id }}" wire:model="selectedMediaIds" class="peer sr-only" aria-label="{{ __('Select :name', ['name' => $libraryItem->original_name]) }}" />

                                    @if ($libraryItem->type === MediaType::Video)
                                        <video src="{{ $libraryItem->url }}#t=0.1" preload="metadata" muted playsinline class="pointer-events-none aspect-square w-full bg-stone-900 object-cover"></video>
                                        <span class="absolute bottom-7 left-1.5"><x-admin.badge variant="neutral">{{ __('Video') }}</x-admin.badge></span>
                                    @else
                                        <img src="{{ $libraryItem->url }}" alt="" loading="lazy" class="aspect-square w-full object-cover" />
                                    @endif

                                    <span class="absolute top-1.5 right-1.5 grid size-5 place-items-center rounded-md bg-white/90 text-transparent ring-1 ring-stone-300 transition peer-checked:bg-brand-500 peer-checked:text-white peer-checked:ring-brand-500 peer-focus-visible:outline-2 peer-focus-visible:outline-brand-500">
                                        <x-admin.icon name="check" class="size-3.5" :stroke-width="3" />
                                    </span>

                                    <span class="block truncate bg-white px-2 py-1 text-[0.6875rem] text-stone-600" title="{{ $libraryItem->original_name }}">{{ $libraryItem->original_name }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-4">{{ $this->libraryMedia->links() }}</div>
                @endif
            </div>

            @error('selectedMediaIds')
                <x-admin.alert variant="danger">{{ $message }}</x-admin.alert>
            @enderror
            @foreach ($errors->get('selectedMediaIds.*') as $messages)
                <x-admin.alert variant="danger">{{ $messages[0] }}</x-admin.alert>
                @break
            @endforeach
        </div>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button wire:click="attachSelected" x-bind:disabled="$wire.selectedMediaIds.length === 0">
                <x-admin.spinner wire:loading wire:target="attachSelected" class="size-4" />
                <span x-text="$wire.selectedMediaIds.length > 0 ? @js(__('Attach')) + ' ' + $wire.selectedMediaIds.length : @js(__('Attach'))"></span>
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>

    <x-admin.modal name="media-details" :title="$this->viewingAttachment?->media->original_name ?? __('Media details')" :description="$this->viewingAttachment ? $this->viewingAttachment->media->type->label().' · '.Number::fileSize($this->viewingAttachment->media->size) : null" max-width="2xl">
        @if ($viewingMedia = $this->viewingAttachment?->media)
            <div class="flex flex-col gap-5">
                @if ($this->viewingNavigation['total'] > 1)
                    <x-admin.media-navigation action="viewMedia" :previous-id="$this->viewingNavigation['previousId']" :next-id="$this->viewingNavigation['nextId']" :position="$this->viewingNavigation['position']" :total="$this->viewingNavigation['total']" />
                @endif

                <div class="overflow-hidden rounded-xl bg-stone-100">
                    @if ($viewingMedia->type === MediaType::Video)
                        <video wire:key="details-video-{{ $viewingMedia->id }}" x-init="$watch('open', (isOpen) => isOpen || $el.pause())" src="{{ $viewingMedia->url }}" controls playsinline class="mx-auto max-h-[55vh] w-full bg-stone-900"></video>
                    @else
                        <img src="{{ $viewingMedia->url }}" alt="{{ $viewingMedia->description ?? $viewingMedia->original_name }}" class="mx-auto max-h-[55vh] w-auto object-contain" />
                    @endif
                </div>

                <div>
                    <h3 class="text-xs text-stone-500">{{ __('Description') }}</h3>
                    @if ($viewingMedia->description)
                        <p class="mt-1 text-sm whitespace-pre-line text-stone-900">{{ $viewingMedia->description }}</p>
                    @else
                        <p class="mt-1 text-sm text-stone-400">{{ __('No description.') }}</p>
                    @endif
                </div>

                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-stone-500">{{ __('File type') }}</dt>
                        <dd class="break-all text-stone-900">{{ $viewingMedia->mime_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-stone-500">{{ __('Uploaded') }}</dt>
                        <dd class="text-stone-900">{{ $viewingMedia->created_at->format('j M Y, H:i') }} · {{ $viewingMedia->creator?->full_name ?? __('Unknown') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-stone-500">{{ __('Also used on') }}</dt>
                        <dd class="mt-1"><x-admin.media-owners :media="$viewingMedia" :excluding="$product" :empty-text="__('Only this product')" /></dd>
                    </div>
                </dl>

                <p class="text-xs text-stone-500">
                    <x-admin.icon name="info" class="inline size-3.5 align-[-2px]" />
                    {{ __('Descriptions are edited in the gallery.') }}
                    <a href="{{ route('admin.gallery', ['search' => $viewingMedia->original_name]) }}" wire:navigate class="font-medium text-brand-600 hover:underline">{{ __('Open in gallery') }}</a>
                </p>
            </div>
        @endif

        <x-slot:footer>
            @if ($viewingMedia = $this->viewingAttachment?->media)
                <x-admin.button variant="secondary" icon="download" :href="$viewingMedia->url" download="{{ $viewingMedia->original_name }}">{{ __('Download') }}</x-admin.button>
            @endif
            <x-admin.button x-on:click="open = false">{{ __('Close') }}</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
