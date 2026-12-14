<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Mizbanha\FilamentMediaLibrary\Models\SpatieMedia;
use Throwable;

/**
 * Spatie mode's storer: the library item is created first, then the file is
 * handed to spatie/laravel-medialibrary as that item's single "file" media,
 * which stores it and queues its conversions. The item mirrors the stored
 * path so the rest of the library reads it like any other file.
 */
final class SpatieStorer
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function store(UploadedFile $file, array $meta, ?int $userId): Model
    {
        [$width, $height] = @getimagesize((string) $file->getRealPath()) ?: [null, null];
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());

        /** @var SpatieMedia $item */
        $item = SpatieMedia::query()->forceCreate(array_filter([
            'disk' => (string) config('media-library.disk', 'public'),
            'directory' => null,
            'filename' => '',
            'original_filename' => $meta['original_filename'] ?? $file->getClientOriginalName(),
            'mime_type' => (string) $file->getMimeType(),
            'extension' => $extension,
            'size_bytes' => (int) $file->getSize(),
            'width' => $width,
            'height' => $height,
            'title' => $meta['title'] ?? null,
            'alt_text' => $meta['alt_text'] ?? null,
            'caption' => $meta['caption'] ?? null,
            'is_active' => $meta['is_active'] ?? true,
            'created_by' => $userId,
            'uuid' => $meta['uuid'] ?? null,
            'tenant_id' => $meta['tenant_id'] ?? null,
            'checksum' => $meta['checksum'] ?? null,
        ], fn ($v): bool => $v !== null));

        try {
            $stored = $item->addMedia((string) $file->getRealPath())
                ->preservingOriginal()
                ->usingName(pathinfo((string) ($meta['original_filename'] ?? $file->getClientOriginalName()), PATHINFO_FILENAME))
                ->usingFileName(PathGenerator::for($file, $extension, null, $meta['original_filename'] ?? null)[1])
                ->toMediaCollection('file');
        } catch (Throwable $e) {
            $item->forceDelete();

            throw $e;
        }

        $item->forceFill([
            'directory' => trim(dirname($stored->getPathRelativeToRoot()), './') ?: null,
            'filename' => $stored->file_name,
        ])->save();

        return $item;
    }
}
