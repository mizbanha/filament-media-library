<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\Events\MediaReplaced;
use Mizbanha\FilamentMediaLibrary\Events\MediaRestored;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaVersion;

/**
 * Swapping the file behind a record (replace, edit, restore) without losing
 * the old one: the current file is kept as a version, the record points at
 * the new file under a new name (so no cache serves the old pixels) and its
 * id — and so every place using it — stays the same.
 *
 * With versions off (or a host table without the column), the old file is
 * deleted, as before.
 */
final class Versions
{
    public function __construct(private readonly Conversions $conversions) {}

    /**
     * Point the record at new bytes.
     *
     * @param  array{mime_type?: string, extension?: string, original_filename?: string}  $describe
     */
    public function swap(Model $media, string $binary, string $reason, ?int $userId, array $describe = []): void
    {
        // Spatie mode: Spatie replaces its single file (and its conversions).
        if (method_exists($media, 'swapLibraryFile')) {
            $media->swapLibraryFile($binary, (string) ($describe['extension'] ?? $media->getAttribute('extension')));
            event(new MediaReplaced($media, $userId, ['reason' => $reason]));

            return;
        }

        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $oldPath = MediaLibrary::path($media);
        $extension = (string) ($describe['extension'] ?? $media->getAttribute('extension'));
        $directory = trim((string) $media->getAttribute('directory'), '/');
        $filename = Str::uuid()->toString().'.'.$extension;
        $newPath = ($directory !== '' ? $directory.'/' : '').$filename;

        $disk->put($newPath, $binary, MediaLibrary::isPrivate($media) ? 'private' : 'public');

        $size = @getimagesizefromstring($binary);
        $keep = MediaLibrary::versionsEnabled();

        try {
            if ($keep) {
                $this->snapshot($media, $oldPath, $reason, $userId);
            }

            $attributes = [
                'filename' => $filename,
                'size_bytes' => strlen($binary),
                // Not an image (a replaced PDF): no dimensions.
                'width' => $size !== false ? (int) $size[0] : null,
                'height' => $size !== false ? (int) $size[1] : null,
            ];

            foreach (['mime_type', 'extension', 'original_filename'] as $key) {
                if (isset($describe[$key])) {
                    $attributes[$key] = $describe[$key];
                }
            }

            if (MediaLibrary::hasColumn('checksum')) {
                $attributes['checksum'] = hash('sha256', $binary);
            }

            $media->forceFill($attributes);

            if ($keep) {
                $media->forceFill(['version' => (int) $media->getAttribute('version') + 1]);
            }

            $media->save();
        } catch (\Throwable $e) {
            $disk->delete($newPath);

            throw $e;
        }

        if (! $keep) {
            $disk->delete($oldPath);
        }

        $this->prune($media);
        Conversions::queue($media);

        event(new MediaReplaced($media, $userId, ['reason' => $reason, 'version' => $media->getAttribute('version')]));
    }

    /** Make an old version current again (the current one becomes a version). */
    public function restore(Model $media, MediaVersion $version, ?int $userId): void
    {
        $binary = (string) Storage::disk($version->disk)->get($version->path);

        $this->swap($media, $binary, 'restore', $userId, [
            'mime_type' => (string) $version->getAttribute('mime_type'),
            'extension' => (string) $version->getAttribute('extension'),
        ]);

        event(new MediaRestored($media, $userId, ['version' => $version->version]));
    }

    private function snapshot(Model $media, string $path, string $reason, ?int $userId): void
    {
        MediaVersion::query()->create([
            'media_id' => $media->getKey(),
            'version' => (int) ($media->getAttribute('version') ?: 1),
            'disk' => (string) $media->getAttribute('disk'),
            'path' => $path,
            'original_filename' => $media->getAttribute('original_filename'),
            'mime_type' => (string) $media->getAttribute('mime_type'),
            'extension' => (string) $media->getAttribute('extension'),
            'size_bytes' => (int) $media->getAttribute('size_bytes'),
            'width' => $media->getAttribute('width'),
            'height' => $media->getAttribute('height'),
            'reason' => $reason,
            'created_by' => $userId,
        ]);
    }

    /** Keep the newest `versions.keep`, and none older than `versions.days`. */
    public function prune(Model $media): void
    {
        if (! MediaLibrary::versionsEnabled()) {
            return;
        }

        $keep = max(1, (int) config('media-library.versions.keep', 10));
        $days = (int) config('media-library.versions.days', 0);

        $old = MediaVersion::query()
            ->where('media_id', $media->getKey())
            ->orderByDesc('version')
            ->get()
            ->filter(fn (MediaVersion $v, int $i): bool => $i >= $keep || ($days > 0 && $v->created_at?->lt(now()->subDays($days))));

        foreach ($old as $version) {
            $this->forget($version);
        }
    }

    public function forget(MediaVersion $version): void
    {
        Storage::disk($version->disk)->delete($version->path);
        $version->delete();
    }

    /** Every version's file goes with the record. */
    public function purge(Model $media): void
    {
        if (! MediaLibrary::schema()->hasTable(MediaLibrary::tableName('versions'))) {
            return;
        }

        foreach (MediaVersion::query()->where('media_id', $media->getKey())->get() as $version) {
            $this->forget($version);
        }
    }

    public function conversions(): Conversions
    {
        return $this->conversions;
    }
}
