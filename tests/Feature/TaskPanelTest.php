<?php

use App\Enums\MediaType;
use App\Models\Comment;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
    $this->task = Task::factory()->create(['title' => 'Steam the cathedral veil']);

    $this->actingAs($this->user);
});

test('clicking a task opens it in the side panel with its comments and attachments', function () {
    Comment::factory()->for($this->task, 'commentable')->create(['comment' => 'Iron on low heat only']);
    MediaAttachment::factory()->create([
        'attachable_type' => Task::MORPH_ALIAS,
        'attachable_id' => $this->task->id,
        'media_id' => Media::factory()->create(['original_name' => 'veil-tear.jpg']),
    ]);

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->assertSet('viewingTaskId', $this->task->id)
        ->assertDispatched('open-modal', name: 'task-panel')
        ->assertSee('Iron on low heat only')
        ->assertSee('veil-tear.jpg');
});

test('archived tasks cannot be opened', function () {
    $this->task->update(['is_archived' => true]);

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->assertNotFound();
});

test('a comment is posted as the signed in user', function () {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('newComment', '  Bride wants it by Friday  ')
        ->call('addComment')
        ->assertHasNoErrors()
        ->assertSet('newComment', '')
        ->assertSee('Bride wants it by Friday');

    expect($this->task->comments()->sole())
        ->comment->toBe('Bride wants it by Friday')
        ->user_id->toBe($this->user->id);
});

test('a comment without text or files is rejected', function () {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('newComment', '   ')
        ->call('addComment')
        ->assertHasErrors(['newComment' => 'required_without']);

    expect(Comment::query()->count())->toBe(0);
});

test('files can be attached to a comment, with or without text', function (string $text) {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('newComment', $text)
        ->set('commentUploads', [
            UploadedFile::fake()->image('hem.jpg'),
            UploadedFile::fake()->create('alteration-notes.pdf', 100, 'application/pdf'),
        ])
        ->assertHasNoErrors()
        ->call('addComment')
        ->assertHasNoErrors()
        ->assertSet('commentUploads', [])
        ->assertSee(['hem.jpg', 'alteration-notes.pdf']);

    $comment = $this->task->comments()->sole();
    $media = $comment->mediaAttachments()->with('media')->get()->pluck('media');

    expect($comment->comment)->toBe($text)
        ->and($media->pluck('original_name')->all())->toBe(['hem.jpg', 'alteration-notes.pdf'])
        ->and($media->pluck('created_by')->unique()->all())->toBe([$this->user->id])
        ->and($this->task->mediaAttachments()->count())->toBe(0);

    Storage::disk('public')->assertExists($media->pluck('path')->all());
})->with([
    'with text' => 'Took the hem up 2cm',
    'files only' => '',
]);

test('a picked file can be removed before the comment is posted', function () {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('commentUploads', [UploadedFile::fake()->image('wrong.jpg'), UploadedFile::fake()->image('right.jpg')])
        ->call('removeCommentUpload', 0)
        ->call('addComment')
        ->assertHasNoErrors();

    expect($this->task->comments()->sole()->mediaAttachments()->with('media')->get()->pluck('media.original_name')->all())->toBe(['right.jpg']);
});

test('unsupported files are rejected as soon as they are picked for a comment', function () {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('commentUploads', [UploadedFile::fake()->create('setup.exe', 100, 'application/x-msdownload')])
        ->assertHasErrors('commentUploads.0');
});

test('people can delete their own comments, which removes the comment\'s attachments but keeps the files in the gallery', function () {
    $comment = Comment::factory()->for($this->task, 'commentable')->create(['user_id' => $this->user->id]);
    $attachment = MediaAttachment::factory()->create([
        'attachable_type' => Comment::MORPH_ALIAS,
        'attachable_id' => $comment->id,
    ]);

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('deleteComment', $comment->id)
        ->assertDispatched('toast', variant: 'success');

    expect($comment->fresh())->toBeNull()
        ->and($attachment->fresh())->toBeNull()
        ->and(Media::query()->find($attachment->media_id))->not->toBeNull();
});

test('a comment cannot be deleted from the panel when it is not the user\'s own comment on this task', function (Comment $comment) {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('deleteComment', $comment->id)
        ->assertNotFound();

    expect($comment->fresh())->not->toBeNull();
})->with([
    'someone else\'s comment' => fn () => Comment::factory()->for($this->task, 'commentable')->create(),
    'their comment on another task' => fn () => Comment::factory()->create(['user_id' => $this->user->id]),
]);

test('images, videos and documents can be attached to a task', function () {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->set('uploads', [
            UploadedFile::fake()->image('stain.jpg'),
            UploadedFile::fake()->create('walkthrough.mp4', 2048, 'video/mp4'),
            UploadedFile::fake()->create('quote.pdf', 100, 'application/pdf'),
        ])
        ->assertHasNoErrors()
        ->assertSet('uploads', [])
        ->assertDispatched('toast', variant: 'success')
        ->assertSee(['stain.jpg', 'walkthrough.mp4', 'quote.pdf']);

    $media = $this->task->mediaAttachments()->with('media')->get()->pluck('media');

    expect($media->pluck('type')->all())->toBe([MediaType::Image, MediaType::Video, MediaType::Document])
        ->and($media->pluck('created_by')->unique()->all())->toBe([$this->user->id]);

    Storage::disk('public')->assertExists($media->pluck('path')->all());
});

test('removing an attachment from a task closes it in the viewer and keeps the file in the gallery', function () {
    $attachment = MediaAttachment::factory()->create([
        'attachable_type' => Task::MORPH_ALIAS,
        'attachable_id' => $this->task->id,
    ]);

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('viewMedia', $attachment->id)
        ->call('detachMedia', $attachment->id)
        ->assertDispatched('toast', variant: 'success')
        ->assertDispatched('close-modal', name: 'task-media-viewer')
        ->assertSet('viewingAttachmentId', null);

    expect($attachment->fresh())->toBeNull()
        ->and(Media::query()->find($attachment->media_id))->not->toBeNull();
});

test('an attachment belonging to another record cannot be removed from the panel', function () {
    $attachment = MediaAttachment::factory()->create();

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('detachMedia', $attachment->id)
        ->assertNotFound();

    expect($attachment->fresh())->not->toBeNull();
});

test('task and comment images and videos open in a viewer that steps through them in panel order, skipping documents', function () {
    $attach = fn ($attachable, Media $media) => MediaAttachment::factory()->for($media)->for($attachable, 'attachable')->create();

    $taskPhoto = $attach($this->task, Media::factory()->create(['original_name' => 'task-photo.jpg']));
    $attach($this->task, Media::factory()->create(['type' => MediaType::Document, 'mime_type' => 'application/pdf', 'original_name' => 'quote.pdf']));
    $comment = Comment::factory()->for($this->task, 'commentable')->create();
    $commentVideo = $attach($comment, Media::factory()->video()->create(['original_name' => 'comment-video.mp4']));

    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('viewMedia', $taskPhoto->id)
        ->assertDispatched('open-modal', name: 'task-media-viewer')
        ->assertSet('mediaViewer.previousId', null)
        ->assertSet('mediaViewer.nextId', $commentVideo->id)
        ->assertSet('mediaViewer.total', 2)
        ->call('viewMedia', $commentVideo->id)
        ->assertSet('mediaViewer.previousId', $taskPhoto->id)
        ->assertSet('mediaViewer.nextId', null)
        ->assertSet('mediaViewer.position', 2)
        ->assertSeeHtml('<video src="'.$commentVideo->media->url.'"');
});

test('the viewer only opens media shown in the panel', function (MediaAttachment $attachment) {
    Livewire::test('pages::admin.tasks')
        ->call('openTask', $this->task->id)
        ->call('viewMedia', $attachment->id)
        ->assertNotFound();
})->with([
    'another record\'s image' => fn () => MediaAttachment::factory()->create(),
    'a document on this task' => fn () => MediaAttachment::factory()
        ->for(Media::factory()->state(['type' => MediaType::Document, 'mime_type' => 'application/pdf']))
        ->for($this->task, 'attachable')
        ->create(),
]);

test('the delete button only shows on the signed in user\'s own comments', function () {
    Comment::factory()->for($this->task, 'commentable')->create(['user_id' => $this->user->id, 'comment' => 'Mine']);
    Comment::factory()->for($this->task, 'commentable')->create(['comment' => 'Theirs']);

    $html = Livewire::test('pages::admin.tasks')->call('openTask', $this->task->id)->html();

    expect(substr_count($html, 'aria-label="Delete comment"'))->toBe(1);
});
