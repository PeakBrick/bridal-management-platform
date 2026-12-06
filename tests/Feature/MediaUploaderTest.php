<?php

use App\Enums\MediaType;
use App\Models\User;
use App\Services\MediaUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    $this->mediaUploader = app(MediaUploader::class);
});

test('media types are worked out from the mime type', function (string $mimeType, MediaType $expectedType) {
    expect(MediaType::fromMimeType($mimeType))->toBe($expectedType);
})->with([
    ['image/png', MediaType::Image],
    ['video/quicktime', MediaType::Video],
    ['application/pdf', MediaType::Document],
    ['text/plain', MediaType::Document],
]);

test('documents are only accepted when allowed', function () {
    expect($this->mediaUploader->acceptedMimeTypes())->toContain('image/jpeg', 'video/mp4')->not->toContain('application/pdf')
        ->and($this->mediaUploader->acceptedMimeTypes(allowDocuments: true))->toContain('application/pdf')
        ->and($this->mediaUploader->limitsDescription())->toBe('JPG, PNG, WebP or GIF up to 10 MB · MP4, MOV or WebM up to 100 MB')
        ->and($this->mediaUploader->limitsDescription(allowDocuments: true))->toEndWith('PDF, Word, Excel, CSV or TXT up to 20 MB');
});

test('each media type has its own size limit', function (UploadedFile $file, bool $passes) {
    $validator = Validator::make(
        ['uploads' => [$file]],
        $this->mediaUploader->rules('uploads', allowDocuments: true),
        $this->mediaUploader->messages('uploads', allowDocuments: true),
    );

    expect($validator->passes())->toBe($passes);
})->with([
    'an image at 10 MB' => fn () => [UploadedFile::fake()->image('a.jpg')->size(10240), true],
    'an image over 10 MB' => fn () => [UploadedFile::fake()->image('a.jpg')->size(10241), false],
    'a video over 10 MB' => fn () => [UploadedFile::fake()->create('a.mp4', 50000, 'video/mp4'), true],
    'a document over 20 MB' => fn () => [UploadedFile::fake()->create('a.pdf', 20481, 'application/pdf'), false],
]);

test('a batch of more than ten files is rejected', function () {
    $validator = Validator::make(
        ['uploads' => collect(range(1, 11))->map(fn (int $index) => UploadedFile::fake()->image("{$index}.jpg"))->all()],
        $this->mediaUploader->rules('uploads'),
        $this->mediaUploader->messages('uploads'),
    );

    expect($validator->errors()->first('uploads'))->toBe('Upload at most 10 files at a time.');
});

test('a stored upload is saved to the public disk and recorded', function () {
    Storage::fake(MediaUploader::DISK);
    $user = User::factory()->create();

    $media = $this->mediaUploader->store(UploadedFile::fake()->create('contract.pdf', 120, 'application/pdf'), 'media/library', $user->id);

    expect($media->type)->toBe(MediaType::Document)
        ->and($media->original_name)->toBe('contract.pdf')
        ->and($media->created_by)->toBe($user->id)
        ->and($media->url)->toBe(Storage::disk(MediaUploader::DISK)->url($media->path));

    Storage::disk(MediaUploader::DISK)->assertExists($media->path);
});
