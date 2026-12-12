<?php

namespace App\View\Components\Admin;

use App\Models\Comment;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * Badges for every record (product, customer, …) a piece of media is attached to,
 * linking to the record's admin page where it has one.
 */
class MediaOwners extends Component
{
    /**
     * @var Collection<int, Model>
     */
    public Collection $owners;

    /**
     * @param  Model|null  $excluding  A record to leave out, such as the page the list is shown on.
     */
    public function __construct(public Media $media, public ?Model $excluding = null, public string $emptyText = '')
    {
        $this->owners = self::ownersOf($media)
            ->reject(fn (Model $owner): bool => $excluding !== null && $owner->is($excluding))
            ->values();
    }

    /**
     * Eager loads for the owners of media reached through `$path`, including the record a comment was posted on.
     * Pass them to `with()`, e.g. `Media::query()->with(MediaOwners::eagerLoads())`.
     *
     * @return array<string, Closure(MorphTo<Model, MediaAttachment>): void>
     */
    public static function eagerLoads(string $path = 'attachments.attachable'): array
    {
        return [
            $path => function (MorphTo $owner): void {
                $owner->morphWith([Comment::class => ['commentable']]);
            },
        ];
    }

    /**
     * The distinct records a piece of media is attached to. Eager load them with `eagerLoads()` to avoid extra queries.
     *
     * @return Collection<int, Model>
     */
    public static function ownersOf(Media $media): Collection
    {
        return $media->attachments
            ->pluck('attachable')
            ->filter()
            ->unique(fn (Model $owner): string => $owner->getMorphClass().':'.$owner->getKey())
            ->values();
    }

    public static function labelFor(Model $owner): string
    {
        if ($owner instanceof Comment && $owner->commentable) {
            return __('Comment on :owner', ['owner' => self::labelFor($owner->commentable)]);
        }

        return $owner->getAttribute('name') ?? $owner->getAttribute('title') ?? Str::headline($owner->getMorphClass()).' #'.$owner->getKey();
    }

    /**
     * The admin page for an owner, when it has one.
     */
    public static function urlFor(Model $owner): ?string
    {
        return match (true) {
            $owner instanceof Product => route('admin.products.show', $owner),
            default => null,
        };
    }

    public function render(): View|Closure|string
    {
        return view('components.admin.media-owners');
    }
}
