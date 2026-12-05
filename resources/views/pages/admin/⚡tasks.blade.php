<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserType;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Tasks')] class extends Component {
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
     * Open tasks grouped by status, in board order.
     *
     * @return Collection<string, Collection<int, Task>>
     */
    #[Computed]
    public function columns(): Collection
    {
        $tasks = Task::query()
            ->with('assignee')
            ->where('is_archived', false)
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
        return User::query()->where('type', UserType::Human)->orderBy('full_name')->pluck('full_name', 'id');
    }

    /**
     * Handle a card dropped at `$position` within the `$status` column.
     */
    public function moveTask(int $taskId, int $position, string $status): void
    {
        $targetStatus = TaskStatus::from($status);

        DB::transaction(function () use ($taskId, $position, $targetStatus): void {
            $task = Task::query()->where('is_archived', false)->findOrFail($taskId);

            if ($task->status !== $targetStatus) {
                $task->status = $targetStatus;
                $task->completed_at = $targetStatus === TaskStatus::Done ? now() : null;
            }

            $siblings = Task::query()
                ->where('is_archived', false)
                ->where('status', $targetStatus)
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

    public function save(): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'assignedTo' => ['required', Rule::exists('users', 'id')],
            'dueDate' => ['nullable', 'date'],
        ], attributes: ['assignedTo' => __('assignee'), 'dueDate' => __('due date')]);

        $attributes = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'status' => $validated['status'],
            'priority' => $validated['priority'],
            'assigned_to' => $validated['assignedTo'],
            'due_date' => $validated['dueDate'] ?: null,
        ];

        $task = $this->editingTaskId ? Task::query()->findOrFail($this->editingTaskId) : null;

        $attributes['completed_at'] = match (true) {
            $validated['status'] !== TaskStatus::Done->value => null,
            $task?->status === TaskStatus::Done => $task->completed_at,
            default => now(),
        };

        if ($task) {
            $task->update($attributes);
        } else {
            Task::query()->create($attributes + [
                'created_by' => auth()->id(),
                'position' => (int) Task::query()->where('status', $validated['status'])->max('position') + 1,
            ]);
        }

        $message = $this->editingTaskId ? __('Task updated.') : __('Task created.');

        $this->resetForm();
        unset($this->columns);
        $this->dispatch('close-modal', name: 'task-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function archive(int $taskId): void
    {
        Task::query()->findOrFail($taskId)->update(['is_archived' => true]);

        unset($this->columns);
        $this->dispatch('close-modal', name: 'task-form');
        $this->dispatch('toast', message: __('Task archived.'), variant: 'success');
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
                @php($columnStatus = \App\Enums\TaskStatus::from($statusValue))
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
                                class="group cursor-grab rounded-xl bg-white p-3.5 shadow-xs ring-1 ring-stone-200/70 transition hover:shadow-md hover:ring-brand-200 active:cursor-grabbing"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <button type="button" wire:sort:ignore wire:click="edit({{ $task->id }})" class="text-left text-sm font-medium text-stone-900 hover:text-brand-700">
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
                                            @php($isOverdue = $task->due_date->isPast() && ! $task->due_date->isToday() && $columnStatus !== \App\Enums\TaskStatus::Done)
                                            <span @class(['inline-flex items-center gap-1', 'font-medium text-rose-600' => $isOverdue])>
                                                <x-admin.icon name="calendar" class="size-3.5" />
                                                {{ $task->due_date->format('j M') }}
                                            </span>
                                        @endif
                                        @if ($task->order_id)
                                            <span class="inline-flex items-center gap-1"><x-admin.icon name="shopping-bag" class="size-3.5" />#{{ $task->order_id }}</span>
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
                <x-admin.select id="task-status" wire:model="status" :options="\App\Enums\TaskStatus::options()" />
            </x-admin.field>

            <x-admin.field :label="__('Priority')" name="priority" required>
                <x-admin.segmented wire:model="priority" name="task-priority" :options="\App\Enums\TaskPriority::options()" class="w-full justify-between" />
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
