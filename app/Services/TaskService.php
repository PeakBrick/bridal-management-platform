<?php

namespace App\Services;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserType;
use App\Models\Comment;
use App\Models\MediaAttachment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates, edits, moves and archives tasks on the board.
 */
class TaskService
{
    /**
     * People tasks can be assigned to: human users, not system accounts. Names keyed by user id.
     *
     * @return Collection<int, string>
     */
    public function assignableUsers(): Collection
    {
        return User::query()->where('type', UserType::Human)->orderBy('full_name')->pluck('full_name', 'id');
    }

    /**
     * Creates a task at the bottom of its column, or updates `$task`.
     * `completed_at` is set when a task becomes done, kept while it stays done, and cleared otherwise.
     *
     * @param  array{title: string, description: string|null, status: TaskStatus|string, priority: TaskPriority|string, assigned_to: int|string, due_date: string|null}  $details
     */
    public function save(?Task $task, array $details, User $createdBy): Task
    {
        $status = $details['status'] instanceof TaskStatus ? $details['status'] : TaskStatus::from($details['status']);

        $attributes = [
            'title' => $details['title'],
            'description' => filled($details['description']) ? $details['description'] : null,
            'status' => $status,
            'priority' => $details['priority'],
            'assigned_to' => $details['assigned_to'],
            'due_date' => filled($details['due_date']) ? $details['due_date'] : null,
            'completed_at' => match (true) {
                $status !== TaskStatus::Done => null,
                $task?->status === TaskStatus::Done => $task->completed_at,
                default => now(),
            },
        ];

        if ($task) {
            $task->update($attributes);

            return $task;
        }

        return Task::query()->create($attributes + [
            'created_by' => $createdBy->id,
            'position' => (int) Task::query()->where('status', $status)->max('position') + 1,
        ]);
    }

    /**
     * Moves a task to `$position` within the `$status` column, renumbering that column so positions stay gapless.
     */
    public function move(Task $task, int $position, TaskStatus $status): void
    {
        DB::transaction(function () use ($task, $position, $status): void {
            if ($task->status !== $status) {
                $task->status = $status;
                $task->completed_at = $status === TaskStatus::Done ? now() : null;
            }

            $siblings = Task::query()
                ->where('is_archived', false)
                ->where('status', $status)
                ->whereKeyNot($task->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $siblings->splice(max(0, min($position, $siblings->count())), 0, [$task]);

            $siblings->values()->each(function (Task $sibling, int $index): void {
                $sibling->position = $index;
                $sibling->save();
            });
        });
    }

    /**
     * The task's images and videos followed by those on its comments, oldest comment first: the order they appear in the task panel.
     * Documents are left out, as they open in a new tab rather than the viewer.
     *
     * @return Collection<int, MediaAttachment>
     */
    public function viewableAttachments(Task $task): Collection
    {
        $task->loadMissing(['mediaAttachments.media', 'comments.mediaAttachments.media']);

        return $task->mediaAttachments
            ->toBase()
            ->merge($task->comments->flatMap(fn (Comment $comment) => $comment->mediaAttachments))
            ->filter(fn (MediaAttachment $attachment): bool => $attachment->media->type->isViewable())
            ->values();
    }

    public function archive(Task $task): void
    {
        $task->update(['is_archived' => true]);
    }
}
