<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum MediaType: string
{
    use HasLabel;

    case Image = 'image';
    case Video = 'video';
    case Document = 'document';

    /**
     * The media type a stored file belongs to, judged by its MIME type.
     */
    public static function fromMimeType(string $mimeType): self
    {
        return match (true) {
            str_starts_with($mimeType, 'image/') => self::Image,
            str_starts_with($mimeType, 'video/') => self::Video,
            default => self::Document,
        };
    }

    /**
     * Whether files of this type can be shown in the in-page media viewer; documents are opened in a new tab instead.
     */
    public function isViewable(): bool
    {
        return $this !== self::Document;
    }

    /**
     * MIME types accepted for uploads of this type.
     *
     * @return list<string>
     */
    public function mimeTypes(): array
    {
        return match ($this) {
            self::Image => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            self::Video => ['video/mp4', 'video/quicktime', 'video/webm'],
            self::Document => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'text/csv',
                'text/plain',
            ],
        };
    }

    /**
     * The largest upload allowed for this type, in kilobytes.
     */
    public function maxKilobytes(): int
    {
        return match ($this) {
            self::Image => 10240,
            self::Video => 102400,
            self::Document => 20480,
        };
    }

    /**
     * The accepted formats as people know them, e.g. "JPG, PNG, WebP or GIF".
     */
    public function formatsLabel(): string
    {
        return match ($this) {
            self::Image => __('JPG, PNG, WebP or GIF'),
            self::Video => __('MP4, MOV or WebM'),
            self::Document => __('PDF, Word, Excel, CSV or TXT'),
        };
    }
}
