<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * The default way an upload becomes a media record: the (already processed)
 * file is stored where PathGenerator says, and the record describes it. Hosts
 * with their own pipeline set `media-library.storer` to their own service with
 * the same store() signature.
 */
final class BasicStorer
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function store(UploadedFile $file, array $meta, ?int $userId): Model
    {
        $private = ($meta['visibility'] ?? null) === 'private';
        $disk = (string) ($private ? config('media-library.private.disk', 'local') : config('media-library.disk', 'public'));
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        [$directory, $filename] = PathGenerator::for($file, $extension, $meta['folder_id'] ?? null, $meta['original_filename'] ?? null);
        $path = ($directory !== '' ? $directory.'/' : '').$filename;

        Storage::disk($disk)->putFileAs($directory, $file, $filename, $private ? 'private' : 'public');

        [$width, $height] = @getimagesize($file->getRealPath()) ?: [null, null];

        try {
            $attributes = [
                'disk' => $disk,
                'directory' => $directory ?: null,
                'filename' => $filename,
                // The name it was uploaded with, even when processing changed the format.
                'original_filename' => $meta['original_filename'] ?? $file->getClientOriginalName(),
                'mime_type' => (string) $file->getMimeType(),
                'extension' => $extension,
                'size_bytes' => $file->getSize(),
                'width' => $width,
                'height' => $height,
                'title' => $meta['title'] ?? null,
                'alt_text' => $meta['alt_text'] ?? null,
                'caption' => $meta['caption'] ?? null,
                'is_active' => $meta['is_active'] ?? true,
                'created_by' => $userId,
            ];

            // Columns a host table may not have: only set what exists.
            foreach (['uuid', 'tenant_id', 'checksum', 'visibility', 'description', 'credit', 'license'] as $optional) {
                if (array_key_exists($optional, $meta) && MediaLibrary::hasColumn($optional)) {
                    $attributes[$optional] = $meta[$optional];
                }
            }

            return MediaLibrary::model()::query()->forceCreate($attributes);
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }
}
