<?php

use App\Enums\MediaType;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
    $this->product = Product::factory()->create(['name' => 'Ivory lace gown', 'quantity' => 3]);
});

test('guests cannot view a product', function () {
    $this->get(route('admin.products.show', $this->product))->assertRedirect(route('login'));
});

test('a product page shows its details', function () {
    $this->actingAs($this->user)
        ->get(route('admin.products.show', $this->product))
        ->assertOk()
        ->assertSee('Ivory lace gown')
        ->assertSee($this->product->category->name)
        ->assertSeeInOrder(['Quantity', '3']);
});

test('an unknown product returns not found', function () {
    $this->actingAs($this->user)->get(route('admin.products.show', 999999))->assertNotFound();
});

test('images and videos can be attached to a product', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->set('uploads', [
            UploadedFile::fake()->image('front.jpg'),
            UploadedFile::fake()->create('walk.mp4', 2048, 'video/mp4'),
        ])
        ->assertHasNoErrors()
        ->assertSet('uploads', [])
        ->assertDispatched('toast', variant: 'success')
        ->assertSee('front.jpg')
        ->assertSee('walk.mp4');

    $attachments = $this->product->mediaAttachments()->with('media')->get();

    expect($attachments)->toHaveCount(2)
        ->and($attachments[0]->media)->type->toBe(MediaType::Image)->created_by->toBe($this->user->id)
        ->and($attachments[1]->media)->type->toBe(MediaType::Video)->mime_type->toBe('video/mp4')
        ->and($attachments[1]->sort_order)->toBeGreaterThan($attachments[0]->sort_order);

    Storage::disk('public')->assertExists($attachments->map(fn (MediaAttachment $attachment): string => $attachment->media->path)->all());
});

test('unsupported or oversized files are rejected', function (UploadedFile $file) {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->set('uploads', [$file])
        ->assertHasErrors('uploads.0');

    expect(Media::query()->count())->toBe(0);
})->with([
    'a document, which only the gallery accepts' => fn () => UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf'),
    'an image over 10 MB' => fn () => UploadedFile::fake()->image('huge.jpg')->size(10241),
    'a video over 100 MB' => fn () => UploadedFile::fake()->create('long.mp4', 102401, 'video/mp4'),
]);

test('any item can be made the cover', function () {
    $first = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 0]);
    $second = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 1]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('makeCover', $second->id);

    expect($this->product->mediaAttachments()->pluck('id')->all())->toBe([$second->id, $first->id]);
});

test('media can be reordered by dragging', function () {
    [$first, $second, $third] = collect(range(0, 2))
        ->map(fn (int $sortOrder) => MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => $sortOrder]))
        ->all();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('reorderMedia', $first->id, 2);

    expect($this->product->mediaAttachments()->pluck('id')->all())->toBe([$second->id, $third->id, $first->id])
        ->and($this->product->mediaAttachments()->pluck('sort_order')->all())->toBe([0, 1, 2]);
});

test('an out of range drop position moves media to the end', function () {
    $first = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 0]);
    $second = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 1]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('reorderMedia', $first->id, 99);

    expect($this->product->mediaAttachments()->pluck('id')->all())->toBe([$second->id, $first->id]);
});

test('media belonging to another product cannot be reordered', function () {
    $otherAttachment = MediaAttachment::factory()->create(['sort_order' => 5]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('reorderMedia', $otherAttachment->id, 0)
        ->assertNotFound();

    expect($otherAttachment->fresh()->sort_order)->toBe(5);
});

test('the gallery picker only offers images and videos not already on the product', function () {
    $attached = Media::factory()->create(['original_name' => 'already-here.jpg']);
    MediaAttachment::factory()->for($this->product, 'attachable')->for($attached)->create();
    $onOtherProduct = Media::factory()->video()->create(['original_name' => 'other-product.mp4']);
    MediaAttachment::factory()->for($onOtherProduct)->create();
    Media::factory()->create(['original_name' => 'loose-photo.jpg']);
    Media::factory()->create(['original_name' => 'invoice.pdf', 'type' => MediaType::Document, 'mime_type' => 'application/pdf']);

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('openLibrary')
        ->assertDispatched('open-modal', name: 'media-library');

    expect($component->instance()->libraryMedia->pluck('original_name')->sort()->values()->all())
        ->toBe(['loose-photo.jpg', 'other-product.mp4']);

    $component->set('libraryType', 'video');

    expect($component->instance()->libraryMedia->pluck('original_name')->all())->toBe(['other-product.mp4']);
});

test('gallery media can be attached to the end of the product media', function () {
    $existing = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 0]);
    $photo = Media::factory()->create();
    $video = Media::factory()->video()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('openLibrary')
        ->set('selectedMediaIds', [(string) $photo->id, (string) $video->id])
        ->call('attachSelected')
        ->assertHasNoErrors()
        ->assertSet('selectedMediaIds', [])
        ->assertDispatched('close-modal', name: 'media-library')
        ->assertDispatched('toast', variant: 'success');

    expect($this->product->mediaAttachments()->pluck('media_id')->all())->toBe([$existing->media_id, $photo->id, $video->id])
        ->and(Media::query()->count())->toBe(3);
});

test('attaching from the gallery skips media that is already attached', function () {
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->set('selectedMediaIds', [(string) $attachment->media_id])
        ->call('attachSelected')
        ->assertHasNoErrors();

    expect($this->product->mediaAttachments()->count())->toBe(1);
});

test('attaching from the gallery requires a valid selection', function () {
    $document = Media::factory()->create(['type' => MediaType::Document, 'mime_type' => 'application/pdf']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('attachSelected')
        ->assertHasErrors(['selectedMediaIds' => 'required'])
        ->set('selectedMediaIds', [(string) $document->id, '999999'])
        ->call('attachSelected')
        ->assertHasErrors(['selectedMediaIds.0' => 'exists', 'selectedMediaIds.1' => 'exists']);

    expect($this->product->mediaAttachments()->count())->toBe(0);
});

test('removing media from a product keeps it and its file in the gallery', function () {
    Storage::disk('public')->put('media/gown.jpg', 'image');
    $media = Media::factory()->create(['path' => 'media/gown.jpg']);
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->for($media)->create();

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('detachMedia', $attachment->id)
        ->assertDispatched('toast', variant: 'success')
        ->call('openLibrary');

    $this->assertModelMissing($attachment);
    $this->assertModelExists($media);
    Storage::disk('public')->assertExists('media/gown.jpg');

    expect($component->instance()->libraryMedia->pluck('id')->all())->toBe([$media->id]);
});

test('removing shared media keeps it on its other owners', function () {
    Storage::disk('public')->put('media/shared.jpg', 'image');
    $media = Media::factory()->create(['path' => 'media/shared.jpg']);
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->for($media)->create();
    MediaAttachment::factory()->for($media)->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])->call('detachMedia', $attachment->id);

    $this->assertModelMissing($attachment);
    $this->assertModelExists($media);
    Storage::disk('public')->assertExists('media/shared.jpg');
});

test('media belonging to another product cannot be detached', function () {
    $otherAttachment = MediaAttachment::factory()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('detachMedia', $otherAttachment->id)
        ->assertNotFound();

    $this->assertModelExists($otherAttachment);
});

test('the cover image is the first image in the product media order', function () {
    MediaAttachment::factory()->for($this->product, 'attachable')->for(Media::factory()->video())->create(['sort_order' => 0]);
    $secondImage = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 2]);
    $firstImage = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 1]);
    MediaAttachment::factory()->create(['sort_order' => 0]);

    expect($this->product->coverImage->id)->toBe($firstImage->id)
        ->and(Product::factory()->create()->coverImage)->toBeNull();

    $this->product->mediaAttachments()->whereKey($firstImage->id)->delete();

    expect($this->product->fresh()->coverImage->id)->toBe($secondImage->id);
});

test('the products list shows each product cover image', function () {
    $cover = MediaAttachment::factory()->for($this->product, 'attachable')->create();
    Product::factory()->create(['name' => 'Bare product']);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.products')
        ->assertSeeHtml('src="'.$cover->media->url.'"')
        ->assertSee('Bare product');
});

test('media details open in a read-only modal', function () {
    $media = Media::factory()->create(['original_name' => 'back-view.jpg', 'description' => 'Back view, cathedral train']);
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->for($media)->create();
    $otherProduct = Product::factory()->create(['name' => 'Cathedral veil']);
    MediaAttachment::factory()->for($otherProduct, 'attachable')->for($media)->create();

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('viewMedia', $attachment->id)
        ->assertSet('viewingAttachmentId', $attachment->id)
        ->assertDispatched('open-modal', name: 'media-details')
        ->assertSee(['Back view, cathedral train', 'Cathedral veil', $media->creator->full_name, 'Open in gallery'])
        ->assertDontSeeHtml('wire:model="description"');

    expect(fn () => $component->set('description', 'Edited here'))->toThrow(Exception::class);
});

test('media on another product cannot be viewed from this product', function () {
    $otherAttachment = MediaAttachment::factory()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('viewMedia', $otherAttachment->id)
        ->assertNotFound();
});

test('removing the media being viewed closes its details', function () {
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('viewMedia', $attachment->id)
        ->call('detachMedia', $attachment->id)
        ->assertSet('viewingAttachmentId', null)
        ->assertDispatched('close-modal', name: 'media-details');
});

test('the media details modal steps through only this product media in display order', function () {
    [$first, $second, $third] = collect(range(0, 2))
        ->map(fn (int $sortOrder) => MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => $sortOrder]))
        ->all();
    MediaAttachment::factory()->create();

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('viewMedia', $first->id)
        ->assertSee('1 of 3');

    expect($component->instance()->viewingNavigation)->toBe(['previousId' => null, 'nextId' => $second->id, 'position' => 1, 'total' => 3]);

    $component->call('viewMedia', $second->id)->call('viewMedia', $third->id)->assertSee('3 of 3');

    expect($component->instance()->viewingNavigation)->toBe(['previousId' => $second->id, 'nextId' => null, 'position' => 3, 'total' => 3]);
});

test('the media details modal follows the order after reordering', function () {
    $first = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 0]);
    $second = MediaAttachment::factory()->for($this->product, 'attachable')->create(['sort_order' => 1]);

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('reorderMedia', $second->id, 0)
        ->call('viewMedia', $first->id);

    expect($component->instance()->viewingNavigation)->toMatchArray(['previousId' => $second->id, 'nextId' => null, 'position' => 2]);
});

test('a single media item shows no navigation', function () {
    $attachment = MediaAttachment::factory()->for($this->product, 'attachable')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.product', ['product' => $this->product])
        ->call('viewMedia', $attachment->id)
        ->assertDontSee('1 of 1');
});
