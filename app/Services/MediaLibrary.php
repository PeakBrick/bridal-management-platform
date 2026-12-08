<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The gallery: adds files to it, describes them, and is the one place media is deleted for good.
 */
class MediaLibrary
{
    public const string LIBRARY_DIRECTORY = 'media/library';

    public function __construct(private MediaUploader $mediaUploader) {}

    /**
     * Stores uploaded files in the gallery without attaching them to anything.
     *
     * @param  iterable<UploadedFile>  $uploads
     * @return Collection<int, Media>
     */
    public function addUploads(iterable $uploads, ?int $uploadedBy): Collection
    {
        return DB::transaction(function () use ($uploads, $uploadedBy): Collection {
            $media = collect();

            foreach ($uploads as $upload) {
                $media->push($this->mediaUploader->store($upload, self::LIBRARY_DIRECTORY, $uploadedBy));
            }

            return $media;
        });
    }

    /**
     * Saves the description, trimmed; a blank description is stored as null.
     */
    public function describe(Media $media, ?string $description): Media
    {
        $media->update(['description' => filled($description) ? trim($description) : null]);

        return $media;
    }

    /**
     * Deletes media everywhere it is used, removing the stored file once the database change commits.
     */
    public function delete(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            $media->attachments()->delete();
            $media->delete();

            DB::afterCommit(fn () => Storage::disk($media->disk)->delete($media->path));
        });
    }

    /**
     * Item counts per media type and the total storage used, across the whole library.
     *
     * @return array{counts: array<string, int>, totalSize: int}
     */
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
}
