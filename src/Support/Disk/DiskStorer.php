<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Disk;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * An upload into a disk source: the file goes into the open folder's directory
 * under the name it was uploaded with (made unique), as anyone looking at the
 * disk would expect — not under a generated path.
 */
final class DiskStorer
{
    /** @param  array<string, mixed>  $meta */
    public function store(UploadedFile $file, array $meta, ?int $userId): Model
    {
        $directory = DiskSource::directoryOf(isset($meta['folder_id']) ? (int) $meta['folder_id'] : null);
        $original = (string) ($meta['original_filename'] ?? $file->getClientOriginalName());
        $filename = DiskSource::freeName($directory, $original);
        $disk = DiskSource::disk();
        $visibility = DiskSource::config()['visibility'];

        $disk->putFileAs($directory, $file, $filename, $visibility);
        $path = ltrim($directory.'/'.$filename, '/');

        [$width, $height] = @getimagesize((string) $file->getRealPath()) ?: [null, null];

        try {
            $attributes = [
                'disk' => (string) config('media-library.disk'),
                'directory' => $directory !== '' ? $directory : null,
                'filename' => $filename,
                'original_filename' => $original,
                'mime_type' => (string) $file->getMimeType(),
                'extension' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                'size_bytes' => $file->getSize(),
                'width' => $width,
                'height' => $height,
                'title' => $meta['title'] ?? null,
                'alt_text' => $meta['alt_text'] ?? null,
                'caption' => $meta['caption'] ?? null,
                'is_active' => $meta['is_active'] ?? true,
                'created_by' => $userId,
            ];

            foreach (['uuid' => $meta['uuid'] ?? (string) Str::uuid(), 'checksum' => $meta['checksum'] ?? null, 'visibility' => $visibility, 'description' => $meta['description'] ?? null] as $column => $value) {
                if (MediaLibrary::hasColumn($column)) {
                    $attributes[$column] = $value;
                }
            }

            return MediaLibrary::model()::query()->forceCreate($attributes);
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
    }
}
