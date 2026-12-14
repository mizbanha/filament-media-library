<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\Events\MediaUploaded;
use Mizbanha\FilamentMediaLibrary\Events\MediaUploading;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Models\MediaAudit;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\SvgSanitizer;
use Mizbanha\FilamentMediaLibrary\Support\UploadRejected;

it('stores an upload in the package model, converted and with its conversions', function () {
    $media = storeMedia(pngUpload('sunrise.png', 3000, 2000));

    expect($media)->toBeInstanceOf(Media::class)
        ->and($media->original_filename)->toBe('sunrise.png')
        ->and($media->mime_type)->toBe('image/webp')
        ->and($media->width)->toBe(2400) // scaled down to processing.max_width
        ->and($media->uuid)->not->toBeNull()
        ->and($media->checksum)->toHaveLength(64);

    Storage::disk('public')->assertExists(MediaLibrary::path($media));

    $media->refresh();
    $thumb = Conversions::path($media, 'thumb');

    expect($thumb)->not->toBeNull()
        ->and(getimagesizefromstring(Storage::disk('public')->get($thumb))[0])->toBe(400)
        ->and(Conversions::responsive($media))->not->toBeEmpty()
        ->and(Conversions::placeholder($media))->toStartWith('data:image/')
        ->and(MediaLibrary::srcset($media))->toContain('320w');
});

it('crops conversions around the focal point', function () {
    $media = storeMedia(pngUpload('wide.png', 1200, 400));
    $media->forceFill(['focal_x' => 0.9, 'focal_y' => 0.5])->save();
    app(Conversions::class)->generate($media);

    $thumb = imagecreatefromstring(Storage::disk('public')->get(Conversions::path($media->refresh(), 'thumb')));

    expect(imagesx($thumb))->toBe(400)->and(imagesy($thumb))->toBe(400);
});

it('offers the existing file when the same bytes are uploaded again', function () {
    $file = pngUpload('a.png', 100, 100, [1, 2, 3]);
    copy($file->getRealPath(), $copy = tempnam(sys_get_temp_dir(), 'dup').'.png');
    $first = storeMedia($file);

    try {
        storeMedia(new UploadedFile($copy, 'b.png', 'image/png', null, true));
        $this->fail('Expected a duplicate');
    } catch (UploadRejected $e) {
        expect($e->duplicateOf)->toBe($first->id);
    }

    expect(fn () => storeMedia(pngUpload('c.png', 100, 100, [1, 2, 3]), null, ['allow_duplicate' => true]))->not->toThrow(UploadRejected::class);
})->skip(fn () => ! function_exists('imagecreatetruecolor'));

it('refuses dangerous files before anything is stored', function (string $name, string $content, string $mime) {
    config(['media-library.accepted_types' => '*']);
    $path = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($path, $content);

    expect(fn () => storeMedia(new UploadedFile($path, $name, $mime, null, true)))->toThrow(UploadRejected::class);
    expect(Media::query()->count())->toBe(0);
})->with([
    'hidden php' => ['photo.php.jpg', "\xFF\xD8\xFF\xE0fake", 'image/jpeg'],
    'php with image bytes' => ['shell.php', 'GIF89a<?php echo 1;', 'image/gif'],
    'html with image bytes' => ['page.html', 'GIF89a<script>alert(1)</script>', 'image/gif'],
    'macro word file' => ['report.docm', 'PK fake', 'application/vnd.ms-word.document.macroEnabled.12'],
]);

it('never stores an executable extension, even when the type rules would pass it', function () {
    config(['media-library.accepted_types' => ['image/*']]);
    $path = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($path, (string) file_get_contents(pngUpload('x.png')->getRealPath()).'<?php echo 1;');

    expect(fn () => storeMedia(new UploadedFile($path, 'shell.PHP', 'image/png', null, true)))->toThrow(UploadRejected::class);
    expect(Media::query()->count())->toBe(0);
});

it('sanitises SVG uploads', function () {
    config(['media-library.accepted_types' => 'image/svg+xml']);
    $path = tempnam(sys_get_temp_dir(), 'svg');
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><rect width="10" height="10"/></a></svg>');

    $media = storeMedia(new UploadedFile($path, 'logo.svg', 'image/svg+xml', null, true));
    $stored = Storage::disk('public')->get(MediaLibrary::path($media));

    expect($stored)->not->toContain('script')->not->toContain('onload')->not->toContain('javascript:')->toContain('<rect');
});

it('strips SVG animation that turns a link into a script', function () {
    $clean = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg"><a href="#"><set attributeName="href" to="javascript:alert(1)"/><animate attributeName="xlink:href" values="javascript:alert(2)"/><animate attributeName="opacity" from="0" to="1"/><rect width="10" height="10"/></a></svg>');

    expect($clean)->not->toContain('javascript:')->not->toContain('<set')->toContain('attributeName="opacity"')->toContain('<rect');
});

it('lets a listener refuse an upload, and logs what was stored', function () {
    Event::listen(MediaUploading::class, function (MediaUploading $event) {
        if ($event->file->getClientOriginalName() === 'blocked.png') {
            $event->reject('Not today.');
        }
    });

    expect(fn () => storeMedia(pngUpload('blocked.png')))->toThrow(UploadRejected::class, 'Not today.');

    storeMedia(pngUpload('ok.png'));

    expect(MediaAudit::query()->where('event', 'uploaded')->count())->toBe(1);
});

it('fires MediaUploaded', function () {
    Event::fake([MediaUploaded::class]);
    storeMedia();
    Event::assertDispatched(MediaUploaded::class);
});

it('keeps the original bytes when asked for "original"', function () {
    $file = pngUpload('raw.png', 3000, 100);
    $bytes = file_get_contents($file->getRealPath());
    $media = storeMedia($file, null, ['format' => 'original']);

    expect($media->mime_type)->toBe('image/png')
        ->and(Storage::disk('public')->get(MediaLibrary::path($media)))->toBe($bytes);
});

it('names files by the configured strategy and directory pattern', function () {
    config(['media-library.filename' => 'original', 'media-library.directory' => 'uploads/{Y}']);
    $media = storeMedia(pngUpload('My Holiday.png'));

    expect($media->directory)->toBe('uploads/'.date('Y'))
        ->and($media->filename)->toStartWith('my-holiday-');
});
