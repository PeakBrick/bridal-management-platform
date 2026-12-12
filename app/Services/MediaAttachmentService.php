<?php

namespace App\Services;

use App\Enums\MediaType;
use App\Models\MediaAttachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Attaches gallery media to any model (products, customers…), keeps it in order, and detaches it.
 * Detaching never deletes the media itself: that only happens in the gallery, through MediaLibrary.
 */
class MediaAttachmentService
{
    /**
     * Media types that can be shown on a model, as opposed to documents that only live in the gallery.
     *
     * @var list<MediaType>
     */
    public const array ATTACHABLE_TYPES = [MediaType::Image, MediaType::Video];

    public function __construct(private MediaUploader $mediaUploader) {}

    /**
     * The model's attachments with their media, in display order.
     *
     * @return Collection<int, MediaAttachment>
     */
    public function attachmentsOf(Model $attachable): Collection
    {
        return $this->queryFor($attachable)->with('media')->get();
    }

    /**
     * Stores uploaded files in `$directory` and attaches them to the end of the model's media.
     *
     * @param  iterable<UploadedFile>  $uploads
     * @return Collection<int, MediaAttachment>
     */
    public function attachUploads(Model $attachable, iterable $uploads, string $directory, ?int $uploadedBy): Collection
    {
        return DB::transaction(function () use ($attachable, $uploads, $directory, $uploadedBy): Collection {
            $nextSortOrder = $this->nextSortOrder($attachable);
            $attachments = new Collection;

            foreach ($uploads as $upload) {
                $media = $this->mediaUploader->store($upload, $directory, $uploadedBy);

                $attachments->push($this->attach($attachable, $media->id, $nextSortOrder++));
            }

            return $attachments;
        });
    }

    /**
     * Attaches existing gallery media to the end of the model's media, skipping any already attached.
     *
     * @param  iterable<int|string>  $mediaIds
     * @return Collection<int, MediaAttachment> the newly created attachments
     */
    public function attachExisting(Model $attachable, iterable $mediaIds): Collection
    {
        return DB::transaction(function () use ($attachable, $mediaIds): Collection {
            $alreadyAttachedIds = $this->queryFor($attachable)->pluck('media_id')->all();
            $nextSortOrder = $this->nextSortOrder($attachable);

            return new Collection(collect($mediaIds)
                ->map(fn (int|string $mediaId): int => (int) $mediaId)
                ->unique()
                ->diff($alreadyAttachedIds)
                ->values()
                ->map(fn (int $mediaId, int $offset): MediaAttachment => $this->attach($attachable, $mediaId, $nextSortOrder + $offset))
                ->all());
        });
    }

    /**
     * Finds one of the model's attachments, failing when it belongs to something else.
     */
    public function findFor(Model $attachable, int $attachmentId): MediaAttachment
    {
        return $this->queryFor($attachable)->findOrFail($attachmentId);
    }

    /**
     * Where `$currentId` sits among `$attachments`, and its neighbours, for stepping through them in a viewer.
     * Everything is null (position 0) when `$currentId` is not among them.
     *
     * @param  SupportCollection<int, MediaAttachment>  $attachments  in display order
     * @return array{attachment: MediaAttachment|null, previousId: int|null, nextId: int|null, position: int, total: int}
     */
    public function navigation(SupportCollection $attachments, ?int $currentId): array
    {
        $attachments = $attachments->values();
        $index = $attachments->search(fn (MediaAttachment $attachment): bool => $attachment->id === $currentId);

        if ($index === false) {
            return ['attachment' => null, 'previousId' => null, 'nextId' => null, 'position' => 0, 'total' => $attachments->count()];
        }

        return [
            'attachment' => $attachments->get($index),
            'previousId' => $attachments->get($index - 1)?->id,
            'nextId' => $attachments->get($index + 1)?->id,
            'position' => $index + 1,
            'total' => $attachments->count(),
        ];
    }

    /**
     * Moves an attachment to `$position`, renumbering the model's attachments so the order stays gapless.
     * Position 0 makes it the cover.
     */
    public function move(MediaAttachment $attachment, int $position): void
    {
        DB::transaction(function () use ($attachment, $position): void {
            $siblings = MediaAttachment::query()
                ->where('attachable_type', $attachment->attachable_type)
                ->where('attachable_id', $attachment->attachable_id)
                ->whereKeyNot($attachment->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $siblings->splice(max(0, min($position, $siblings->count())), 0, [$attachment]);

            $siblings->values()->each(function (MediaAttachment $sibling, int $index): void {
                if ($sibling->sort_order !== $index) {
                    $sibling->update(['sort_order' => $index]);
                }
            });
        });
    }

    /**
     * Removes the media from the model only; the file stays in the gallery.
     */
    public function detach(MediaAttachment $attachment): void
    {
        $attachment->delete();
    }

    /**
     * @return Builder<MediaAttachment>
     */
    private function queryFor(Model $attachable): Builder
    {
        return MediaAttachment::query()
            ->whereMorphedTo('attachable', $attachable)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    private function nextSortOrder(Model $attachable): int
    {
        return (int) MediaAttachment::query()->whereMorphedTo('attachable', $attachable)->max('sort_order') + 1;
    }

    private function attach(Model $attachable, int $mediaId, int $sortOrder): MediaAttachment
    {
        return MediaAttachment::query()->create([
            'attachable_type' => $attachable->getMorphClass(),
            'attachable_id' => $attachable->getKey(),
            'media_id' => $mediaId,
            'sort_order' => $sortOrder,
        ]);
    }
}
