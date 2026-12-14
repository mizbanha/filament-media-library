<?php

use Illuminate\Http\UploadedFile;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Tests\TestCase;

uses(TestCase::class)->in('Feature');

/** A real PNG of the given size and colour. */
function pngUpload(string $name = 'photo.png', int $w = 640, int $h = 480, ?array $rgb = null): UploadedFile
{
    // A different colour each time, so two uploads are never duplicates by accident.
    $rgb ??= [random_int(0, 255), random_int(0, 255), random_int(0, 255)];
    $image = imagecreatetruecolor($w, $h);
    imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
    $path = tempnam(sys_get_temp_dir(), 'mlt').'.png';
    imagepng($image, $path);

    return new UploadedFile($path, $name, 'image/png', null, true);
}

function storeMedia(?UploadedFile $file = null, ?int $folderId = null, array $options = []): Media
{
    /** @var Media */
    return MediaLibrary::store($file ?? pngUpload(), ['title' => ['en' => 'Photo']], auth()->id(), $folderId, $options);
}
