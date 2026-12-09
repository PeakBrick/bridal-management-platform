<?php

namespace App\Services;

use App\Enums\MediaType;
use App\Models\Media;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Validates and stores uploaded images and videos (and, where allowed, documents) in the media library.
 */
class MediaUploader
{
    public const string DISK = 'public';

    public const int MAX_FILES_PER_BATCH = 10;

    /**
     * The media types accepted by an uploader.
     *
     * @return list<MediaType>
     */
    public function acceptedTypes(bool $allowDocuments = false): array
    {
        return $allowDocuments
            ? [...MediaAttachmentService::ATTACHABLE_TYPES, MediaType::Document]
            : MediaAttachmentService::ATTACHABLE_TYPES;
    }

    /**
     * @return list<string>
     */
    public function acceptedMimeTypes(bool $allowDocuments = false): array
    {
        return array_merge(...array_map(fn (MediaType $type): array => $type->mimeTypes(), $this->acceptedTypes($allowDocuments)));
    }

    /**
     * Validation rules for a batch of uploads held in the Livewire property `$property`.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(string $property, bool $allowDocuments = false): array
    {
        return [
            $property => ['array', 'max:'.self::MAX_FILES_PER_BATCH],
            "{$property}.*" => [
                'file',
                'mimetypes:'.implode(',', $this->acceptedMimeTypes($allowDocuments)),
                function (string $attribute, UploadedFile $file, Closure $fail): void {
                    $type = MediaType::fromMimeType((string) $file->getMimeType());

                    if ($file->getSize() > $type->maxKilobytes() * 1024) {
                        $fail(__(':type files may not be larger than :size MB.', ['type' => $type->label(), 'size' => $type->maxKilobytes() / 1024]));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(string $property, bool $allowDocuments = false): array
    {
        $formats = array_map(fn (MediaType $type): string => $type->formatsLabel(), $this->acceptedTypes($allowDocuments));

        return [
            "{$property}.max" => __('Upload at most :max files at a time.'),
            "{$property}.*.mimetypes" => __('Only :formats files can be uploaded.', ['formats' => implode(' · ', $formats)]),
        ];
    }

    /**
     * The accepted formats and their size limits, for showing beside an upload field.
     */
    public function limitsDescription(bool $allowDocuments = false): string
    {
        return collect($this->acceptedTypes($allowDocuments))
            ->map(fn (MediaType $type): string => __(':formats up to :size MB', ['formats' => $type->formatsLabel(), 'size' => $type->maxKilobytes() / 1024]))
            ->implode(' · ');
    }

    /**
     * Store an uploaded file under `$directory` and record it in the media library.
     */
    public function store(UploadedFile $upload, string $directory, ?int $createdBy): Media
    {
        $mimeType = (string) $upload->getMimeType();

        return Media::query()->create([
            'type' => MediaType::fromMimeType($mimeType),
            'disk' => self::DISK,
            'path' => $upload->store($directory, self::DISK),
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $mimeType,
            'size' => $upload->getSize(),
            'created_by' => $createdBy,
        ]);
    }
}
