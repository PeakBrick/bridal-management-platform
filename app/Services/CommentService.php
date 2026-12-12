<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\MediaAttachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Adds and removes comments, with their attachments, on any commentable model (tasks…).
 */
class CommentService
{
    public function __construct(private MediaAttachmentService $mediaAttachments, private MediaUploader $mediaUploader) {}

    /**
     * Validation rules for a new comment: text, files or both, held in the Livewire properties `$textProperty` and `$uploadsProperty`.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(string $textProperty, string $uploadsProperty): array
    {
        return [
            $textProperty => ["required_without:{$uploadsProperty}", 'nullable', 'string', 'max:5000'],
            ...$this->mediaUploader->rules($uploadsProperty, allowDocuments: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(string $textProperty, string $uploadsProperty): array
    {
        return [
            "{$textProperty}.required_without" => __('Write a comment or attach a file.'),
            ...$this->mediaUploader->messages($uploadsProperty, allowDocuments: true),
        ];
    }

    /**
     * Posts a comment and attaches any uploaded files to it.
     *
     * @param  iterable<UploadedFile>  $uploads
     */
    public function add(Model $commentable, string $comment, User $author, iterable $uploads = []): Comment
    {
        return DB::transaction(function () use ($commentable, $comment, $author, $uploads): Comment {
            $newComment = Comment::query()->create([
                'user_id' => $author->id,
                'commentable_type' => $commentable->getMorphClass(),
                'commentable_id' => $commentable->getKey(),
                'comment' => trim($comment),
            ]);

            $this->mediaAttachments->attachUploads($newComment, $uploads, "media/comments/{$newComment->id}", $author->id);

            return $newComment;
        });
    }

    /**
     * Deletes one of `$author`'s comments on the model, failing when the comment is someone else's or belongs to another record.
     * Its attachments are removed from the comment, but the files stay in the gallery.
     */
    public function deleteOwn(Model $commentable, int $commentId, User $author): void
    {
        $comment = Comment::query()
            ->whereMorphedTo('commentable', $commentable)
            ->where('user_id', $author->id)
            ->findOrFail($commentId);

        DB::transaction(function () use ($comment): void {
            MediaAttachment::query()->whereMorphedTo('attachable', $comment)->delete();
            $comment->delete();
        });
    }
}
