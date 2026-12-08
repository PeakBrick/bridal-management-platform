<?php

use App\Models\Customer;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use App\Models\User;
use App\Services\MediaAttachmentService;
use App\Services\MediaLibrary;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
    $this->product = Product::factory()->create();
    $this->mediaAttachments = app(MediaAttachmentService::class);
});

test('uploads are attached to the end of a model\'s media', function () {
    $existing = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 3]);

    $attachments = $this->mediaAttachments->attachUploads($this->product, [
        UploadedFile::fake()->image('front.jpg'),
        UploadedFile::fake()->image('back.jpg'),
    ], 'media/products/'.$this->product->id, $this->user->id);

    expect($attachments->pluck('sort_order')->all())->toBe([4, 5])
        ->and($this->mediaAttachments->attachmentsOf($this->product)->pluck('id')->first())->toBe($existing->id);

    Storage::disk('public')->assertExists($attachments->first()->media->path);
});

test('attaching gallery media skips anything already attached', function () {
    $attached = MediaAttachment::factory()->for($this->product, 'attachable')->create();
    $newMedia = Media::factory()->create();

    $created = $this->mediaAttachments->attachExisting($this->product, [(string) $attached->media_id, $newMedia->id, $newMedia->id]);

    expect($created)->toHaveCount(1)
        ->and($created->first()->media_id)->toBe($newMedia->id)
        ->and($this->mediaAttachments->attachmentsOf($this->product))->toHaveCount(2);
});

test('media can be attached to models other than products', function () {
    $customer = Customer::factory()->create();
    $media = Media::factory()->create();

    $this->mediaAttachments->attachExisting($customer, [$media->id]);

    expect($this->mediaAttachments->attachmentsOf($customer)->first()->attachable->is($customer))->toBeTrue()
        ->and($this->mediaAttachments->attachmentsOf($this->product))->toHaveCount(0);
});

test('moving an attachment keeps the order gapless and only touches that model', function () {
    [$first, $second, $third] = collect(range(0, 2))->map(fn (int $order) => MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => $order * 10]));
    $elsewhere = MediaAttachment::factory()->for(Product::factory()->create(), 'attachable')->create(['sort_order' => 7]);

    $this->mediaAttachments->move($third, 0);

    expect($this->mediaAttachments->attachmentsOf($this->product)->map->only('id', 'sort_order')->all())->toBe([
        ['id' => $third->id, 'sort_order' => 0],
        ['id' => $first->id, 'sort_order' => 1],
        ['id' => $second->id, 'sort_order' => 2],
    ])->and($elsewhere->fresh()->sort_order)->toBe(7);
});

test('an attachment of another model cannot be found through this one', function () {
    $elsewhere = MediaAttachment::factory()->for(Product::factory()->create(), 'attachable')->create();

    $this->mediaAttachments->findFor($this->product, $elsewhere->id);
})->throws(ModelNotFoundException::class);

test('detaching keeps the media in the gallery', function () {
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->create();

    $this->mediaAttachments->detach($attachment);

    $this->assertModelMissing($attachment);
    $this->assertModelExists($attachment->media);
});

test('the gallery stores uploads unattached', function () {
    $media = app(MediaLibrary::class)->addUploads([UploadedFile::fake()->create('price-list.pdf', 10, 'application/pdf')], $this->user->id);

    expect($media)->toHaveCount(1)
        ->and($media->first()->path)->toStartWith(MediaLibrary::LIBRARY_DIRECTORY)
        ->and($media->first()->attachments)->toHaveCount(0);
});

test('descriptions are trimmed and blank ones are cleared', function () {
    $media = Media::factory()->create();
    $mediaLibrary = app(MediaLibrary::class);

    expect($mediaLibrary->describe($media, '  Back view  ')->description)->toBe('Back view')
        ->and($mediaLibrary->describe($media, '   ')->description)->toBeNull();
});

test('deleting from the gallery removes attachments and the file', function () {
    Storage::disk('public')->put('media/library/gown.jpg', 'image');
    $media = Media::factory()->create(['disk' => 'public', 'path' => 'media/library/gown.jpg']);
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->for($media)->create();

    app(MediaLibrary::class)->delete($media);

    $this->assertModelMissing($media);
    $this->assertModelMissing($attachment);
    Storage::disk('public')->assertMissing('media/library/gown.jpg');
});
