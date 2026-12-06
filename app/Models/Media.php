<?php

namespace App\Models;

use App\Enums\MediaType;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property MediaType $type
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string|null $description
 * @property string $mime_type
 * @property int $size
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'disk', 'path', 'original_name', 'description', 'mime_type', 'size', 'created_by'])]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    public const string UPLOAD_DISK = 'public';

    public const int MAX_UPLOADS_PER_BATCH = 10;

    public const int MAX_IMAGE_KILOBYTES = 10240;

    public const int MAX_VIDEO_KILOBYTES = 102400;

    public const int MAX_DOCUMENT_KILOBYTES = 20480;

    public const int MAX_DESCRIPTION_LENGTH = 1000;

    /**
     * @var list<string>
     */
    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * @var list<string>
     */
    public const array VIDEO_MIME_TYPES = ['video/mp4', 'video/quicktime', 'video/webm'];

    /**
     * PDF, Word, Excel, CSV and plain text files.
     *
     * @var list<string>
     */
    public const array DOCUMENT_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/plain',
    ];

    /**
     * @return list<string>
     */
    public static function uploadableMimeTypes(bool $allowDocuments = false): array
    {
        return [
            ...self::IMAGE_MIME_TYPES,
            ...self::VIDEO_MIME_TYPES,
            ...($allowDocuments ? self::DOCUMENT_MIME_TYPES : []),
        ];
    }

    public static function typeForMimeType(string $mimeType): MediaType
    {
        return match (true) {
            str_starts_with($mimeType, 'image/') => MediaType::Image,
            str_starts_with($mimeType, 'video/') => MediaType::Video,
            default => MediaType::Document,
        };
    }

    public static function maxKilobytesFor(MediaType $type): int
    {
        return match ($type) {
            MediaType::Image => self::MAX_IMAGE_KILOBYTES,
            MediaType::Video => self::MAX_VIDEO_KILOBYTES,
            MediaType::Document => self::MAX_DOCUMENT_KILOBYTES,
        };
    }

    /**
     * Validation rules for a batch of uploads held in `$property`: images and videos, plus documents when allowed.
     *
     * @return array<string, list<mixed>>
     */
    public static function uploadRules(string $property, bool $allowDocuments = false): array
    {
        return [
            $property => ['array', 'max:'.self::MAX_UPLOADS_PER_BATCH],
            "{$property}.*" => [
                'file',
                'mimetypes:'.implode(',', self::uploadableMimeTypes($allowDocuments)),
                function (string $attribute, UploadedFile $file, Closure $fail): void {
                    $type = self::typeForMimeType((string) $file->getMimeType());
                    $maxKilobytes = self::maxKilobytesFor($type);

                    if ($file->getSize() > $maxKilobytes * 1024) {
                        $fail(__(':type files may not be larger than :size MB.', ['type' => $type->label(), 'size' => $maxKilobytes / 1024]));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function uploadMessages(string $property, bool $allowDocuments = false): array
    {
        return [
            "{$property}.max" => __('Upload at most :max files at a time.'),
            "{$property}.*.mimetypes" => __('Only :types can be uploaded.', ['types' => self::uploadableDescription($allowDocuments)]),
        ];
    }

    /**
     * A human-readable summary of the accepted file types and their size limits.
     */
    public static function uploadLimitsDescription(bool $allowDocuments = false): string
    {
        $limits = [
            __('JPG, PNG, WebP or GIF up to :size MB', ['size' => self::MAX_IMAGE_KILOBYTES / 1024]),
            __('MP4, MOV or WebM up to :size MB', ['size' => self::MAX_VIDEO_KILOBYTES / 1024]),
        ];

        if ($allowDocuments) {
            $limits[] = __('PDF, Word, Excel, CSV or TXT up to :size MB', ['size' => self::MAX_DOCUMENT_KILOBYTES / 1024]);
        }

        return implode(' · ', $limits);
    }

    private static function uploadableDescription(bool $allowDocuments): string
    {
        return $allowDocuments
            ? __('images, videos and PDF, Word, Excel, CSV or TXT documents')
            : __('JPG, PNG, WebP or GIF images and MP4, MOV or WebM videos');
    }

    /**
     * Store an uploaded file under `$directory` and record it in the library.
     */
    public static function storeUpload(UploadedFile $upload, string $directory, ?int $createdBy): self
    {
        $mimeType = (string) $upload->getMimeType();

        return self::query()->create([
            'type' => self::typeForMimeType($mimeType),
            'disk' => self::UPLOAD_DISK,
            'path' => $upload->store($directory, self::UPLOAD_DISK),
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $mimeType,
            'size' => $upload->getSize(),
            'created_by' => $createdBy,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'size' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<MediaAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MediaAttachment::class);
    }

    /**
     * The public URL of the stored file.
     */
    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
