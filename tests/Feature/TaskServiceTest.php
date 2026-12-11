<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskService;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->details = [
        'title' => 'Steam the ivory gown',
        'description' => '',
        'status' => TaskStatus::Todo->value,
        'priority' => TaskPriority::High->value,
        'assigned_to' => $this->user->id,
        'due_date' => '',
    ];
});

test('a new task goes to the bottom of its column', function () {
    Task::factory()->create(['status' => TaskStatus::Todo, 'position' => 4]);

    $task = app(TaskService::class)->save(null, $this->details, $this->user);

    expect($task->position)->toBe(5)
        ->and($task->created_by)->toBe($this->user->id)
        ->and($task->description)->toBeNull()
        ->and($task->due_date)->toBeNull()
        ->and($task->completed_at)->toBeNull();
});

test('completed_at is set when a task is done, kept while it stays done, and cleared otherwise', function () {
    $taskService = app(TaskService::class);

    $this->travelTo(now()->subDay());
    $task = $taskService->save(null, ['status' => TaskStatus::Done->value] + $this->details, $this->user);
    $completedAt = $task->completed_at;
    $this->travelBack();

    expect($completedAt)->not->toBeNull();

    $taskService->save($task, ['status' => TaskStatus::Done->value, 'title' => 'Renamed'] + $this->details, $this->user);

    expect($task->fresh()->completed_at->equalTo($completedAt))->toBeTrue();

    $taskService->save($task, $this->details, $this->user);

    expect($task->fresh()->completed_at)->toBeNull();
});

test('moving a task renumbers its new column and marks it done there', function () {
    $first = Task::factory()->create(['status' => TaskStatus::Done, 'position' => 0]);
    $second = Task::factory()->create(['status' => TaskStatus::Done, 'position' => 1]);
    $moving = Task::factory()->create(['status' => TaskStatus::Todo]);

    app(TaskService::class)->move($moving, 1, TaskStatus::Done);

    expect($first->fresh()->position)->toBe(0)
        ->and($moving->fresh()->position)->toBe(1)
        ->and($moving->fresh()->status)->toBe(TaskStatus::Done)
        ->and($moving->fresh()->completed_at)->not->toBeNull()
        ->and($second->fresh()->position)->toBe(2);
});

test('a task can be archived', function () {
    $task = Task::factory()->create();

    app(TaskService::class)->archive($task);

    expect($task->fresh()->is_archived)->toBeTrue();
});

test('only human users can be assigned tasks', function () {
    $bot = User::factory()->bot()->create();

    expect(app(TaskService::class)->assignableUsers()->keys()->all())->toBe([$this->user->id])
        ->and(app(TaskService::class)->assignableUsers()->has($bot->id))->toBeFalse();
});
