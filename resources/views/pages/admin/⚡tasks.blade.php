<?php

use App\Enums\MediaType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\MediaAttachment;
use App\Models\Task;
use App\Services\CommentService;
use App\Services\MediaAttachmentService;
use App\Services\MediaUploader;
use App\Services\TaskService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Tasks')] class extends Component {
    use WithFileUploads;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $assignee = '';

    public ?int $editingTaskId = null;

    public string $title = '';

    public string $description = '';

    public string $status = 'todo';

    public string $priority = 'low';

    public string $assignedTo = '';

    public string $dueDate = '';

    /**
     * The task shown in the side panel.
     */
    public ?int $viewingTaskId = null;

    /**
     * The task or comment image/video shown in the media viewer.
     */
    public ?int $viewingAttachmentId = null;

    public string $newComment = '';

    /**
     * Files picked for the comment being written, attached when it is posted.
     *
     * @var array<int, UploadedFile>
     */
    public array $commentUploads = [];

    /**
     * Files dropped onto the side panel, stored as soon as they arrive.
     *
     * @var array<int, UploadedFile>
     */
    public array $uploads = [];

    /**
     * Open tasks grouped by status, in board order.
     *
     * @return Collection<string, Collection<int, Task>>
     */
    #[Computed]
    public function columns(): Collection
    {
        $tasks = Task::query()
            ->with('assignee')
            ->withCount(['comments', 'mediaAttachments'])
            ->onBoard()
            ->when($this->search !== '', fn ($query) => $query->where('title', 'like', "%{$this->search}%"))
            ->when($this->assignee !== '', fn ($query) => $query->where('assigned_to', $this->assignee))
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Task $task): string => $task->status->value);

        return collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status): array => [
            $status->value => $tasks->get($status->value, collect()),
        ]);
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function users(): Collection
    {
        return app(TaskService::class)->assignableUsers();
    }

    /**
     * The task open in the side panel, with its comments and attachments.
     */
    #[Computed]
    public function viewingTask(): ?Task
    {
        return $this->viewingTaskId
            ? Task::query()
                ->with(['assignee', 'creator', 'comments.user', 'comments.mediaAttachments.media', 'mediaAttachments.media'])
                ->onBoard()
                ->find($this->viewingTaskId)
            : null;
    }

    /**
     * Images and videos on the open task and its comments, in the order they appear in the panel.
     *
     * @return Collection<int, MediaAttachment>
     */
    #[Computed]
    public function viewableAttachments(): Collection
    {
        return $this->viewingTask ? app(TaskService::class)->viewableAttachments($this->viewingTask) : collect();
    }

    /**
     * The attachment open in the media viewer, with its neighbours for stepping through the task's images and videos.
     *
     * @return array{attachment: MediaAttachment|null, previousId: int|null, nextId: int|null, position: int, total: int}
     */
    #[Computed]
    public function mediaViewer(): array
    {
        return app(MediaAttachmentService::class)->navigation($this->viewableAttachments, $this->viewingAttachmentId);
    }

    /**
     * The `accept` list for the comment file picker.
     */
    #[Computed]
    public function commentFileTypes(): string
    {
        return implode(',', app(MediaUploader::class)->acceptedMimeTypes(allowDocuments: true));
    }

    public function viewMedia(int $attachmentId): void
    {
        abort_unless($this->viewableAttachments->contains('id', $attachmentId), 404);

        $this->viewingAttachmentId = $attachmentId;
        unset($this->mediaViewer);

        $this->dispatch('open-modal', name: 'task-media-viewer');
    }

    public function openTask(int $taskId): void
    {
        $this->viewingTaskId = Task::query()->onBoard()->findOrFail($taskId)->id;
        $this->reset('newComment', 'commentUploads', 'uploads', 'viewingAttachmentId');
        $this->resetValidation();
        unset($this->viewingTask);

        $this->dispatch('open-modal', name: 'task-panel');
    }

    /**
     * Check picked files straight away, so problems show before the comment is posted.
     */
    public function updatedCommentUploads(MediaUploader $mediaUploader): void
    {
        $this->validate($mediaUploader->rules('commentUploads', allowDocuments: true), $mediaUploader->messages('commentUploads', allowDocuments: true));
    }

    public function removeCommentUpload(int $index): void
    {
        unset($this->commentUploads[$index]);
        $this->commentUploads = array_values($this->commentUploads);
        $this->resetValidation('commentUploads*');
    }

    /**
     * Post the comment with any picked files. Text is optional when files are attached.
     */
    public function addComment(CommentService $comments): void
    {
        $this->validate(
            $comments->rules('newComment', 'commentUploads'),
            $comments->messages('newComment', 'commentUploads'),
            ['newComment' => __('comment')],
        );

        $comments->add($this->panelTask(), $this->newComment, auth()->user(), $this->commentUploads);

        $this->reset('newComment', 'commentUploads');
        unset($this->viewingTask, $this->columns);
    }

    public function deleteComment(int $commentId, CommentService $comments): void
    {
        $comments->deleteOwn($this->panelTask(), $commentId, auth()->user());

        unset($this->viewingTask, $this->columns);
        $this->dispatch('toast', message: __('Comment deleted.'), variant: 'success');
    }

    /**
     * Store files dropped onto the side panel as soon as Livewire has received them.
     */
    public function updatedUploads(MediaUploader $mediaUploader, MediaAttachmentService $mediaAttachments): void
    {
        $this->validate($mediaUploader->rules('uploads', allowDocuments: true), $mediaUploader->messages('uploads', allowDocuments: true));

        $task = $this->panelTask();
        $count = $mediaAttachments->attachUploads($task, $this->uploads, "media/tasks/{$task->id}", auth()->id())->count();

        $this->reset('uploads');
        unset($this->viewingTask, $this->columns);

        $this->dispatch('toast', message: trans_choice('{1} :count file added.|[2,*] :count files added.', $count, ['count' => $count]), variant: 'success');
    }

    public function detachMedia(int $attachmentId, MediaAttachmentService $mediaAttachments): void
    {
        $mediaAttachments->detach($mediaAttachments->findFor($this->panelTask(), $attachmentId));

        if ($this->viewingAttachmentId === $attachmentId) {
            $this->viewingAttachmentId = null;
            $this->dispatch('close-modal', name: 'task-media-viewer');
        }

        unset($this->viewingTask, $this->columns);
        $this->dispatch('toast', message: __('Attachment removed.'), variant: 'success');
    }

    /**
     * Handle a card dropped at `$position` within the `$status` column.
     */
    public function moveTask(int $taskId, int $position, string $status, TaskService $taskService): void
    {
        $taskService->move(Task::query()->onBoard()->findOrFail($taskId), $position, TaskStatus::from($status));

        unset($this->columns);
    }

    public function create(string $status = 'todo'): void
    {
        $this->resetForm();
        $this->status = TaskStatus::tryFrom($status)?->value ?? TaskStatus::Todo->value;
        $this->assignedTo = (string) (auth()->id() ?? '');

        $this->dispatch('open-modal', name: 'task-form');
    }

    public function edit(int $taskId): void
    {
        $task = Task::query()->findOrFail($taskId);

        $this->dispatch('close-modal', name: 'task-panel');
        $this->resetValidation();
        $this->editingTaskId = $task->id;
        $this->title = $task->title;
        $this->description = $task->description ?? '';
        $this->status = $task->status->value;
        $this->priority = $task->priority->value;
        $this->assignedTo = (string) $task->assigned_to;
        $this->dueDate = $task->due_date?->toDateString() ?? '';

        $this->dispatch('open-modal', name: 'task-form');
    }

    public function save(TaskService $taskService): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'assignedTo' => ['required', Rule::exists('users', 'id')],
            'dueDate' => ['nullable', 'date'],
        ], attributes: ['assignedTo' => __('assignee'), 'dueDate' => __('due date')]);

        $taskService->save(
            $this->editingTaskId ? Task::query()->findOrFail($this->editingTaskId) : null,
            [
                'title' => $validated['title'],
                'description' => $validated['description'],
                'status' => $validated['status'],
                'priority' => $validated['priority'],
                'assigned_to' => $validated['assignedTo'],
                'due_date' => $validated['dueDate'],
            ],
            auth()->user(),
        );

        $message = $this->editingTaskId ? __('Task updated.') : __('Task created.');

        $this->resetForm();
        unset($this->columns, $this->viewingTask);
        $this->dispatch('close-modal', name: 'task-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function archive(int $taskId, TaskService $taskService): void
    {
        $taskService->archive(Task::query()->findOrFail($taskId));

        $this->viewingTaskId = null;
        unset($this->columns, $this->viewingTask);
        $this->dispatch('close-modal', name: 'task-form');
        $this->dispatch('close-modal', name: 'task-panel');
        $this->dispatch('toast', message: __('Task archived.'), variant: 'success');
    }

    /**
     * The task open in the side panel, failing when there is none (or it has been archived).
     */
    private function panelTask(): Task
    {
        return Task::query()->onBoard()->findOrFail($this->viewingTaskId);
    }

    private function resetForm(): void
    {
        $this->reset('editingTaskId', 'title', 'description', 'status', 'priority', 'assignedTo', 'dueDate');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    @php
        $columnStyles = [
            'todo' => 'bg-stone-400',
            'in_progress' => 'bg-sky-500',
            'blocked' => 'bg-rose-500',
            'done' => 'bg-emerald-500',
        ];
    @endphp

    <x-admin.page-header :title="__('Tasks')" :description="__('Fittings, alterations, cleaning runs and follow-ups. Drag cards to update their status.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Tasks') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('New task') }}</x-admin.button>
    </x-admin.page-header>

    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="w-full sm:max-w-xs">
            <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search tasks…')" :aria-label="__('Search tasks')" />
        </div>
        <div class="w-full sm:w-56">
            <x-admin.select wire:model.live="assignee" :options="$this->users" :placeholder="__('Everyone')" :aria-label="__('Filter by assignee')" />
        </div>
    </div>

    <div class="-mx-4 overflow-x-auto px-4 pb-2 scrollbar-thin sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
        <div class="grid min-w-max auto-cols-[19rem] grid-flow-col gap-4 xl:min-w-0 xl:auto-cols-fr">
            @foreach ($this->columns as $statusValue => $tasks)
                @php($columnStatus = TaskStatus::from($statusValue))
                <section wire:key="column-{{ $statusValue }}" class="flex flex-col rounded-2xl bg-stone-100/70 p-2 ring-1 ring-stone-200/50">
                    <header class="flex items-center justify-between px-2 pt-1 pb-3">
                        <h2 class="flex items-center gap-2 text-sm font-semibold text-stone-800">
                            <span class="size-2 rounded-full {{ $columnStyles[$statusValue] ?? 'bg-stone-400' }}"></span>
                            {{ $columnStatus->label() }}
                            <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-stone-500 tabular-nums ring-1 ring-stone-200/70">{{ $tasks->count() }}</span>
                        </h2>
                        <x-admin.button variant="ghost" size="sm" square icon="plus" wire:click="create('{{ $statusValue }}')" :aria-label="__('Add task to :status', ['status' => $columnStatus->label()])" />
                    </header>

                    <ul
                        wire:sort="moveTask"
                        wire:sort:group="tasks"
                        wire:sort:group-id="{{ $statusValue }}"
                        class="flex min-h-32 flex-1 flex-col gap-2"
                    >
                        @foreach ($tasks as $task)
                            <li
                                wire:key="task-{{ $task->id }}"
                                wire:sort:item="{{ $task->id }}"
                                x-on:click="$wire.openTask({{ $task->id }})"
                                class="group cursor-grab rounded-xl bg-white p-3.5 shadow-xs ring-1 ring-stone-200/70 transition hover:shadow-md hover:ring-brand-200 active:cursor-grabbing"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <button type="button" wire:sort:ignore class="text-left text-sm font-medium text-stone-900 hover:text-brand-700">
                                        {{ $task->title }}
                                    </button>
                                    <x-admin.badge :variant="$task->priority->color()" class="shrink-0">{{ $task->priority->label() }}</x-admin.badge>
                                </div>

                                @if ($task->description)
                                    <p class="mt-1.5 line-clamp-2 text-xs text-stone-500">{{ $task->description }}</p>
                                @endif

                                <div class="mt-3 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 text-xs text-stone-500">
                                        @if ($task->due_date)
                                            @php($isOverdue = $task->due_date->isPast() && ! $task->due_date->isToday() && $columnStatus !== TaskStatus::Done)
                                            <span @class(['inline-flex items-center gap-1', 'font-medium text-rose-600' => $isOverdue])>
                                                <x-admin.icon name="calendar" class="size-3.5" />
                                                {{ $task->due_date->format('j M') }}
                                            </span>
                                        @endif
                                        @if ($task->order_id)
                                            <span class="inline-flex items-center gap-1"><x-admin.icon name="shopping-bag" class="size-3.5" />#{{ $task->order_id }}</span>
                                        @endif
                                        @if ($task->comments_count)
                                            <span class="inline-flex items-center gap-1" title="{{ trans_choice('{1} :count comment|[2,*] :count comments', $task->comments_count, ['count' => $task->comments_count]) }}"><x-admin.icon name="message-square" class="size-3.5" />{{ $task->comments_count }}</span>
                                        @endif
                                        @if ($task->media_attachments_count)
                                            <span class="inline-flex items-center gap-1" title="{{ trans_choice('{1} :count attachment|[2,*] :count attachments', $task->media_attachments_count, ['count' => $task->media_attachments_count]) }}"><x-admin.icon name="paperclip" class="size-3.5" />{{ $task->media_attachments_count }}</span>
                                        @endif
                                    </div>
                                    <x-admin.avatar :name="$task->assignee->full_name" size="xs" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </div>

    @php($panelTask = $this->viewingTask)
    <x-admin.drawer name="task-panel" :title="$panelTask?->title" max-width="xl">
        @if ($panelTask)
            <div wire:key="task-panel-{{ $panelTask->id }}" class="flex flex-col gap-8">
                <section class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-admin.badge variant="neutral">{{ $panelTask->status->label() }}</x-admin.badge>
                        <x-admin.badge :variant="$panelTask->priority->color()">{{ $panelTask->priority->label() }}</x-admin.badge>
                    </div>

                    @if ($panelTask->description)
                        <p class="text-sm whitespace-pre-line text-stone-700">{{ $panelTask->description }}</p>
                    @else
                        <p class="text-sm text-stone-400">{{ __('No description.') }}</p>
                    @endif

                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-stone-50 p-4 text-sm ring-1 ring-stone-200/60">
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Assignee') }}</dt>
                            <dd class="mt-1 flex items-center gap-2 font-medium text-stone-900">
                                <x-admin.avatar :name="$panelTask->assignee->full_name" size="xs" />
                                {{ $panelTask->assignee->full_name }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Due date') }}</dt>
                            <dd class="mt-1 font-medium text-stone-900">{{ $panelTask->due_date?->format('j M Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Created by') }}</dt>
                            <dd class="mt-1 font-medium text-stone-900">{{ $panelTask->creator->full_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Order') }}</dt>
                            <dd class="mt-1 font-medium text-stone-900">{{ $panelTask->order_id ? '#'.$panelTask->order_id : '—' }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="flex flex-col gap-3">
                    <h3 class="text-sm font-semibold text-stone-900">{{ __('Attachments') }}</h3>

                    <x-admin.media-dropzone id="task-media-input" wire:model="uploads" documents compact />

                    @if ($panelTask->mediaAttachments->isNotEmpty())
                        <ul class="flex flex-col gap-2">
                            @foreach ($panelTask->mediaAttachments as $attachment)
                                @php($media = $attachment->media)
                                <li wire:key="task-attachment-{{ $attachment->id }}" class="flex items-center gap-3 rounded-xl p-2 ring-1 ring-stone-200/70">
                                    @if (! $media->type->isViewable())
                                        <a href="{{ $media->url }}" target="_blank" rel="noopener" class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-stone-100 text-stone-400">
                                            <x-admin.icon name="file-text" class="size-5" />
                                        </a>
                                        <a href="{{ $media->url }}" target="_blank" rel="noopener" class="min-w-0 flex-1 hover:text-brand-700">
                                            <span class="block truncate text-sm font-medium text-stone-900">{{ $media->original_name }}</span>
                                            <span class="block text-xs text-stone-500">{{ $media->type->label() }} · {{ Number::fileSize($media->size) }}</span>
                                        </a>
                                    @else
                                        <button type="button" wire:click="viewMedia({{ $attachment->id }})" class="grid size-12 shrink-0 cursor-zoom-in place-items-center overflow-hidden rounded-lg bg-stone-100 text-stone-400" aria-label="{{ __('View :name', ['name' => $media->original_name]) }}">
                                            @if ($media->type === MediaType::Image)
                                                <img src="{{ $media->url }}" alt="{{ $media->description ?? $media->original_name }}" loading="lazy" class="size-full object-cover" />
                                            @else
                                                <x-admin.icon name="play" class="size-5" />
                                            @endif
                                        </button>
                                        <button type="button" wire:click="viewMedia({{ $attachment->id }})" class="min-w-0 flex-1 text-left hover:text-brand-700">
                                            <span class="block truncate text-sm font-medium text-stone-900">{{ $media->original_name }}</span>
                                            <span class="block text-xs text-stone-500">{{ $media->type->label() }} · {{ Number::fileSize($media->size) }}</span>
                                        </button>
                                    @endif
                                    <x-admin.button variant="ghost" size="sm" square icon="download" :href="$media->url" download="{{ $media->original_name }}" :aria-label="__('Download :name', ['name' => $media->original_name])" />
                                    <x-admin.button
                                        variant="ghost-danger"
                                        size="sm"
                                        square
                                        icon="x"
                                        wire:click="detachMedia({{ $attachment->id }})"
                                        wire:confirm="{{ __('Remove :name from this task? It will stay in the gallery.', ['name' => $media->original_name]) }}"
                                        :aria-label="__('Remove :name', ['name' => $media->original_name])"
                                    />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="flex flex-col gap-4">
                    <h3 class="text-sm font-semibold text-stone-900">
                        {{ __('Comments') }}
                        <span class="ml-1 font-normal text-stone-400 tabular-nums">{{ $panelTask->comments->count() }}</span>
                    </h3>

                    @forelse ($panelTask->comments as $comment)
                        <article wire:key="task-comment-{{ $comment->id }}" class="flex gap-3">
                            <x-admin.avatar :name="$comment->user->full_name" size="sm" />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm">
                                        <span class="font-semibold text-stone-900">{{ $comment->user->full_name }}</span>
                                        <time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->format('j M Y, H:i') }}" class="ml-1 text-xs text-stone-400">{{ $comment->created_at->diffForHumans() }}</time>
                                    </p>
                                    @if ($comment->isAuthoredBy(auth()->user()))
                                        <x-admin.button
                                            variant="ghost-danger"
                                            size="sm"
                                            square
                                            icon="trash"
                                            wire:click="deleteComment({{ $comment->id }})"
                                            wire:confirm="{{ __('Delete this comment?') }}"
                                            :aria-label="__('Delete comment')"
                                        />
                                    @endif
                                </div>
                                @if ($comment->comment !== '')
                                    <p class="mt-1 text-sm break-words whitespace-pre-line text-stone-700">{{ $comment->comment }}</p>
                                @endif

                                @if ($comment->mediaAttachments->isNotEmpty())
                                    <ul class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($comment->mediaAttachments as $attachment)
                                            @php($media = $attachment->media)
                                            <li wire:key="comment-attachment-{{ $attachment->id }}">
                                                @if ($media->type === MediaType::Image)
                                                    <button type="button" wire:click="viewMedia({{ $attachment->id }})" class="block size-20 cursor-zoom-in overflow-hidden rounded-lg bg-stone-100 ring-1 ring-stone-200/70 transition hover:ring-brand-300" title="{{ $media->original_name }}">
                                                        <img src="{{ $media->url }}" alt="{{ $media->description ?? $media->original_name }}" loading="lazy" class="size-full object-cover" />
                                                    </button>
                                                @elseif ($media->type->isViewable())
                                                    <button type="button" wire:click="viewMedia({{ $attachment->id }})" class="flex max-w-56 items-center gap-2 rounded-lg bg-stone-50 px-2.5 py-2 text-left text-xs ring-1 ring-stone-200/70 transition hover:ring-brand-300">
                                                        <x-admin.icon name="play" class="size-4 text-stone-400" />
                                                        <span class="min-w-0">
                                                            <span class="block truncate font-medium text-stone-800">{{ $media->original_name }}</span>
                                                            <span class="block text-stone-500">{{ Number::fileSize($media->size) }}</span>
                                                        </span>
                                                    </button>
                                                @else
                                                    <a href="{{ $media->url }}" target="_blank" rel="noopener" class="flex max-w-56 items-center gap-2 rounded-lg bg-stone-50 px-2.5 py-2 text-xs ring-1 ring-stone-200/70 transition hover:ring-brand-300">
                                                        <x-admin.icon name="file-text" class="size-4 text-stone-400" />
                                                        <span class="min-w-0">
                                                            <span class="block truncate font-medium text-stone-800">{{ $media->original_name }}</span>
                                                            <span class="block text-stone-500">{{ Number::fileSize($media->size) }}</span>
                                                        </span>
                                                    </a>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="text-sm text-stone-400">{{ __('No comments yet.') }}</p>
                    @endforelse

                    <form wire:submit="addComment" class="flex flex-col gap-2">
                        <x-admin.field :label="__('Add a comment')" for="task-comment" name="newComment">
                            <x-admin.textarea
                                id="task-comment"
                                wire:model="newComment"
                                rows="3"
                                :placeholder="__('Write a comment…')"
                                x-on:keydown.meta.enter.prevent="$el.form.requestSubmit()"
                                x-on:keydown.ctrl.enter.prevent="$el.form.requestSubmit()"
                            />
                        </x-admin.field>

                        @if ($commentUploads)
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($commentUploads as $index => $upload)
                                    <li wire:key="comment-upload-{{ $index }}-{{ $upload->getFilename() }}" class="flex max-w-56 items-center gap-1.5 rounded-lg bg-stone-50 py-1 pr-1 pl-2.5 text-xs text-stone-700 ring-1 ring-stone-200/70">
                                        <x-admin.icon name="paperclip" class="size-3.5 text-stone-400" />
                                        <span class="truncate">{{ $upload->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removeCommentUpload({{ $index }})" class="rounded p-0.5 text-stone-400 hover:bg-stone-200 hover:text-stone-700">
                                            <span class="sr-only">{{ __('Remove :name', ['name' => $upload->getClientOriginalName()]) }}</span>
                                            <x-admin.icon name="x" class="size-3.5" />
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @error('commentUploads')
                            <x-admin.alert variant="danger">{{ $message }}</x-admin.alert>
                        @enderror
                        @foreach ($errors->get('commentUploads.*') as $messages)
                            <x-admin.alert variant="danger">{{ $messages[0] }}</x-admin.alert>
                            @break
                        @endforeach

                        <div class="flex items-center justify-between gap-2">
                            <div
                                x-data="{ uploading: false, progress: 0 }"
                                x-on:livewire-upload-start="uploading = true; progress = 0"
                                x-on:livewire-upload-progress="progress = $event.detail.progress"
                                x-on:livewire-upload-finish="uploading = false"
                                x-on:livewire-upload-cancel="uploading = false"
                                x-on:livewire-upload-error="uploading = false"
                                class="flex items-center gap-2"
                            >
                                <input
                                    type="file"
                                    multiple
                                    id="task-comment-files"
                                    accept="{{ $this->commentFileTypes }}"
                                    wire:model="commentUploads"
                                    class="sr-only"
                                />
                                <x-admin.button variant="ghost" size="sm" icon="paperclip" x-on:click="document.getElementById('task-comment-files').click()" x-bind:disabled="uploading">{{ __('Attach files') }}</x-admin.button>
                                <span x-show="uploading" x-cloak class="text-xs text-stone-500 tabular-nums" x-text="progress + '%'"></span>
                            </div>

                            <x-admin.button type="submit" size="sm" icon="message-square" wire:loading.attr="disabled" wire:target="commentUploads">
                                <x-admin.spinner wire:loading wire:target="addComment" class="size-4" />
                                {{ __('Comment') }}
                            </x-admin.button>
                        </div>
                    </form>
                </section>
            </div>
        @endif

        {{-- Lives inside the drawer: the drawer makes everything outside itself inert while it is open. --}}
        @php($viewer = $this->mediaViewer)
        <x-admin.modal
            name="task-media-viewer"
            :title="$viewer['attachment']?->media->original_name ?? __('Media')"
            :description="$viewer['attachment'] ? $viewer['attachment']->media->type->label().' · '.Number::fileSize($viewer['attachment']->media->size) : null"
            max-width="2xl"
        >
            @if ($viewedMedia = $viewer['attachment']?->media)
                <div wire:key="task-media-viewer-{{ $viewer['attachment']->id }}" class="flex flex-col gap-5">
                    @if ($viewer['total'] > 1)
                        <x-admin.media-navigation action="viewMedia" :previous-id="$viewer['previousId']" :next-id="$viewer['nextId']" :position="$viewer['position']" :total="$viewer['total']" />
                    @endif

                    <div class="overflow-hidden rounded-xl bg-stone-100">
                        @if ($viewedMedia->type === MediaType::Video)
                            <video src="{{ $viewedMedia->url }}" controls playsinline preload="metadata" class="max-h-[65vh] w-full bg-stone-900"></video>
                        @else
                            <img src="{{ $viewedMedia->url }}" alt="{{ $viewedMedia->description ?? $viewedMedia->original_name }}" class="mx-auto max-h-[65vh] w-auto object-contain" />
                        @endif
                    </div>

                    <div class="flex justify-end">
                        <x-admin.button variant="secondary" size="sm" icon="download" :href="$viewedMedia->url" download="{{ $viewedMedia->original_name }}">{{ __('Download') }}</x-admin.button>
                    </div>
                </div>
            @endif
        </x-admin.modal>

        @if ($panelTask)
            <x-slot:footer>
                <x-admin.button variant="ghost-danger" icon="inbox" class="mr-auto" wire:click="archive({{ $panelTask->id }})" wire:confirm="{{ __('Archive this task?') }}">{{ __('Archive') }}</x-admin.button>
                <x-admin.button variant="secondary" icon="pencil" wire:click="edit({{ $panelTask->id }})">{{ __('Edit task') }}</x-admin.button>
            </x-slot:footer>
        @endif
    </x-admin.drawer>

    <x-admin.modal name="task-form" :title="$editingTaskId ? __('Edit task') : __('New task')" max-width="xl">
        <form wire:submit="save" id="task-form" class="grid gap-4 sm:grid-cols-2">
            <x-admin.field :label="__('Title')" for="task-title" name="title" required class="sm:col-span-2">
                <x-admin.input id="task-title" wire:model="title" :placeholder="__('e.g. Second fitting – ivory lace gown')" />
            </x-admin.field>

            <x-admin.field :label="__('Description')" for="task-description" name="description" class="sm:col-span-2">
                <x-admin.textarea id="task-description" wire:model="description" rows="3" />
            </x-admin.field>

            <x-admin.field :label="__('Assignee')" for="task-assignee" name="assignedTo" required>
                <x-admin.select id="task-assignee" wire:model="assignedTo" :options="$this->users" :placeholder="__('Choose someone')" />
            </x-admin.field>

            <x-admin.field :label="__('Due date')" for="task-due" name="dueDate">
                <x-admin.input id="task-due" type="date" wire:model="dueDate" />
            </x-admin.field>

            <x-admin.field :label="__('Status')" for="task-status" name="status" required>
                <x-admin.select id="task-status" wire:model="status" :options="TaskStatus::options()" />
            </x-admin.field>

            <x-admin.field :label="__('Priority')" name="priority" required>
                <x-admin.segmented wire:model="priority" name="task-priority" :options="TaskPriority::options()" class="w-full justify-between" />
            </x-admin.field>
        </form>

        <x-slot:footer>
            @if ($editingTaskId)
                <x-admin.button variant="ghost-danger" icon="inbox" class="sm:mr-auto" wire:click="archive({{ $editingTaskId }})">{{ __('Archive') }}</x-admin.button>
            @endif
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="task-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingTaskId ? __('Save changes') : __('Create task') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
