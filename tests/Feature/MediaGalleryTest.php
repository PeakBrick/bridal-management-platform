<?php

use App\Enums\MediaType;
use App\Models\Comment;
use App\Models\Customer;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
});

test('the gallery lists media from every product along with unattached media', function () {
    $gown = Product::factory()->create(['name' => 'Ivory lace gown']);
    $veil = Product::factory()->create(['name' => 'Cathedral veil']);
    MediaAttachment::factory()->for($gown, 'attachable')->for(Media::factory()->state(['original_name' => 'gown-front.jpg']))->create();
    MediaAttachment::factory()->for($veil, 'attachable')->for(Media::factory()->video()->state(['original_name' => 'veil-walk.mp4']))->create();
    Media::factory()->create(['original_name' => 'loose-photo.jpg']);

    $this->actingAs($this->user)
        ->get(route('admin.gallery'))
        ->assertOk()
        ->assertSee(['gown-front.jpg', 'veil-walk.mp4', 'loose-photo.jpg', 'Ivory lace gown', 'Cathedral veil']);
});

test('the gallery can be filtered by type, name and usage', function () {
    MediaAttachment::factory()->for(Media::factory()->state(['original_name' => 'attached-photo.jpg']))->create();
    Media::factory()->video()->create(['original_name' => 'loose-video.mp4']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->set('type', 'video')
        ->assertSee('loose-video.mp4')
        ->assertDontSee('attached-photo.jpg')
        ->set('type', '')
        ->set('usage', 'attached')
        ->assertSee('attached-photo.jpg')
        ->assertDontSee('loose-video.mp4')
        ->set('usage', '')
        ->set('search', 'loose')
        ->assertSee('loose-video.mp4')
        ->assertDontSee('attached-photo.jpg');
});

test('the summary counts media by type and adds up their size', function () {
    Media::factory()->count(2)->create(['size' => 1000]);
    Media::factory()->video()->create(['size' => 3000]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->tap(fn ($component) => expect($component->instance()->summary)->toBe([
            'counts' => ['image' => 2, 'video' => 1],
            'totalSize' => 5000,
        ]));
});

test('media can be previewed', function () {
    $media = Media::factory()->create(['original_name' => 'detail-shot.jpg']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $media->id)
        ->assertSet('previewingMediaId', $media->id)
        ->assertDispatched('open-modal', name: 'media-preview')
        ->assertSee($media->creator->full_name);
});

test('deleting media removes it from products and deletes the file', function () {
    Storage::disk('public')->put('media/gown.jpg', 'image');
    $media = Media::factory()->create(['path' => 'media/gown.jpg']);
    $attachment = MediaAttachment::factory()->for($media)->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $media->id)
        ->call('delete', $media->id)
        ->assertSet('previewingMediaId', null)
        ->assertDispatched('close-modal', name: 'media-preview')
        ->assertDispatched('toast', variant: 'success');

    $this->assertModelMissing($media);
    $this->assertModelMissing($attachment);
    Storage::disk('public')->assertMissing('media/gown.jpg');
});

test('media can be uploaded straight to the gallery without a product', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->set('type', 'video')
        ->set('uploads', [UploadedFile::fake()->image('lookbook.jpg'), UploadedFile::fake()->create('runway.mp4', 2048, 'video/mp4')])
        ->assertHasNoErrors()
        ->assertSet('uploads', [])
        ->assertSet('type', '')
        ->assertDispatched('toast', variant: 'success')
        ->assertSee(['lookbook.jpg', 'runway.mp4']);

    $media = Media::query()->orderBy('id')->get();

    expect($media)->toHaveCount(2)
        ->and($media->pluck('type')->map->value->all())->toBe(['image', 'video'])
        ->and($media->every(fn (Media $item): bool => $item->created_by === $this->user->id && str_starts_with($item->path, 'media/library/')))->toBeTrue()
        ->and(MediaAttachment::query()->count())->toBe(0);

    Storage::disk('public')->assertExists($media->pluck('path')->all());
});

test('documents can be uploaded to the gallery', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->set('uploads', [
            UploadedFile::fake()->create('contract.pdf', 500, 'application/pdf'),
            UploadedFile::fake()->create('measurements.xlsx', 50, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ])
        ->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'success')
        ->assertSee(['contract.pdf', 'measurements.xlsx']);

    $documents = Media::query()->orderBy('id')->get();

    expect($documents->pluck('type')->unique()->all())->toBe([MediaType::Document])
        ->and($documents->pluck('mime_type')->first())->toBe('application/pdf');

    Storage::disk('public')->assertExists($documents->pluck('path')->all());
});

test('a pdf preview embeds the document', function () {
    $pdf = Media::factory()->document()->create(['original_name' => 'contract.pdf']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $pdf->id)
        ->assertSeeHtml('<iframe')
        ->assertSee('Open');
});

test('gallery uploads are validated', function (UploadedFile $file) {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->set('uploads', [$file])
        ->assertHasErrors('uploads.0');

    expect(Media::query()->count())->toBe(0);
})->with([
    'an unsupported file' => fn () => UploadedFile::fake()->create('installer.zip', 100, 'application/zip'),
    'a document over 20 MB' => fn () => UploadedFile::fake()->create('scan.pdf', 20481, 'application/pdf'),
]);

test('media attached to something other than a product lists its owner without a link', function () {
    $customer = Customer::factory()->create(['name' => 'Amara Okafor']);
    $product = Product::factory()->create(['name' => 'Ivory lace gown']);
    $media = Media::factory()->create();
    MediaAttachment::factory()->for($media)->for($customer, 'attachable')->create();
    MediaAttachment::factory()->for($media)->for($product, 'attachable')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->assertSee('+1 more')
        ->call('preview', $media->id)
        ->assertSee(['Amara Okafor', 'Ivory lace gown'])
        ->assertSeeHtml('href="'.route('admin.products.show', $product).'"');
});

test('media attached to a task comment names the task it was posted on', function () {
    $task = Task::factory()->create(['title' => 'Steam the cathedral veil']);
    $comment = Comment::factory()->for($task, 'commentable')->create();
    $media = Media::factory()->create();
    MediaAttachment::factory()->for($media)->for($comment, 'attachable')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $media->id)
        ->assertSee('Comment on Steam the cathedral veil');
});

test('a media description can be added, changed and cleared from the preview', function () {
    $media = Media::factory()->create(['description' => null]);

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.gallery')
        ->call('preview', $media->id)
        ->assertSet('description', '')
        ->set('description', '  Back view, cathedral train  ')
        ->call('saveDescription')
        ->assertHasNoErrors()
        ->assertSet('description', 'Back view, cathedral train')
        ->assertDispatched('toast', variant: 'success');

    expect($media->fresh()->description)->toBe('Back view, cathedral train');

    $component->set('description', '')->call('saveDescription');

    expect($media->fresh()->description)->toBeNull();
});

test('opening a preview loads that item description', function () {
    $first = Media::factory()->create(['description' => 'Front lace detail']);
    $second = Media::factory()->create(['description' => null]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $first->id)
        ->assertSet('description', 'Front lace detail')
        ->set('description', 'Unsaved edit')
        ->call('preview', $second->id)
        ->assertSet('description', '');

    expect($first->fresh()->description)->toBe('Front lace detail');
});

test('media descriptions are limited in length', function () {
    $media = Media::factory()->create(['description' => 'Original']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->call('preview', $media->id)
        ->set('description', str_repeat('a', 1001))
        ->call('saveDescription')
        ->assertHasErrors(['description' => 'max']);

    expect($media->fresh()->description)->toBe('Original');
});

test('the gallery can be searched by description', function () {
    Media::factory()->create(['original_name' => 'IMG_0042.jpg', 'description' => 'Cathedral veil with pearl trim']);
    Media::factory()->create(['original_name' => 'IMG_0043.jpg', 'description' => 'Groom suit lapel']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.gallery')
        ->set('search', 'pearl')
        ->assertSee('IMG_0042.jpg')
        ->assertDontSee('IMG_0043.jpg');
});
