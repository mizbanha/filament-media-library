<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Disk;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Symfony\Component\Mime\MimeTypes;

/**
 * Keeps a disk source's index in step with the disk: one directory at a time,
 * as folders are opened, or all of it (media-library:sync). Files and folders
 * that appeared are added, ones that are gone are forgotten (never deleted —
 * they already are), a file that changed gets new thumbnails.
 */
final class DiskIndex
{
    /** Read one folder's directory, unless that was done less than `sync_ttl` seconds ago. */
    public function sync(?int $folderId, bool $force = false): void
    {
        if (! DiskSource::active()) {
            return;
        }

        $config = DiskSource::config();
        $key = 'media-library:disk-sync:'.$config['name'].':'.($folderId ?? 'root');

        if (! $force && $config['sync_ttl'] > 0 && Cache::has($key)) {
            return;
        }

        DiskSource::$syncing = true;

        try {
            $this->read($folderId);
        } finally {
            DiskSource::$syncing = false;
        }

        if ($config['sync_ttl'] > 0) {
            Cache::put($key, true, $config['sync_ttl']);
        }
    }

    /** Every directory under the root. @return array{folders: int, files: int} */
    public function syncAll(?int $folderId = null): array
    {
        $this->sync($folderId, force: true);
        $counts = ['folders' => 0, 'files' => MediaLibrary::queryWithTrashed()->where('folder_id', $folderId)->count()];

        foreach (MediaFolder::query()->where('parent_id', $folderId)->pluck('id') as $child) {
            $counts['folders']++;
            $sub = $this->syncAll((int) $child);
            $counts['folders'] += $sub['folders'];
            $counts['files'] += $sub['files'];
        }

        return $counts;
    }

    private function read(?int $folderId): void
    {
        $disk = DiskSource::disk();
        $directory = DiskSource::directoryOf($folderId);
        $derived = (string) config('media-library.derived_directory');
        $directories = [];
        $files = [];

        /** @var FilesystemOperator $driver */
        $driver = $disk->getDriver();

        foreach ($driver->listContents($directory, false) as $item) {
            $name = basename($item->path());

            // Hidden entries (sidecars, the thumbnails directory) are the library's own.
            if (str_starts_with($name, '.') || $item->path() === $derived) {
                continue;
            }

            if ($item instanceof DirectoryAttributes) {
                $directories[$name] = true;
            } elseif ($item instanceof FileAttributes) {
                $files[$name] = $item;
            }
        }

        $this->syncFolders($folderId, $directories);
        $this->syncFiles($folderId, $directory, $files);
    }

    /** @param  array<string, true>  $directories */
    private function syncFolders(?int $folderId, array $directories): void
    {
        $known = MediaFolder::query()->where('parent_id', $folderId)->get()->keyBy('name');

        foreach (array_keys($directories) as $name) {
            if (! $known->has($name)) {
                MediaFolder::query()->create(['name' => $name, 'parent_id' => $folderId]);
            }
        }

        foreach ($known as $name => $folder) {
            if (! isset($directories[$name])) {
                $this->forgetFolder($folder);
            }
        }
    }

    /** @param  array<string, FileAttributes>  $files */
    private function syncFiles(?int $folderId, string $directory, array $files): void
    {
        $known = MediaLibrary::queryWithTrashed()->where('folder_id', $folderId)->get()->keyBy('filename');
        $config = DiskSource::config();

        foreach ($files as $name => $file) {
            $media = $known->get($name);

            if ($media === null) {
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $attributes = [
                    'disk' => (string) config('media-library.disk'),
                    'directory' => $directory !== '' ? $directory : null,
                    'filename' => $name,
                    'original_filename' => $name,
                    'mime_type' => (MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? null) ?: 'application/octet-stream',
                    'extension' => $extension,
                    'size_bytes' => (int) $file->fileSize(),
                    'is_active' => true,
                    'folder_id' => $folderId,
                    'created_at' => $file->lastModified() ? now()->setTimestamp((int) $file->lastModified()) : now(),
                ];

                foreach (['uuid' => (string) Str::uuid(), 'visibility' => $config['visibility']] as $column => $value) {
                    if (MediaLibrary::hasColumn($column)) {
                        $attributes[$column] = $value;
                    }
                }

                $media = MediaLibrary::model()::query()->forceCreate($attributes);
                app(DiskSource::class)->readSidecar($media);

                continue;
            }

            // Replaced on the disk: new size, new thumbnails.
            if ((int) $media->getAttribute('size_bytes') !== (int) $file->fileSize()) {
                $media->forceFill(['size_bytes' => (int) $file->fileSize(), 'width' => null, 'height' => null])->saveQuietly();

                if (MediaLibrary::hasColumn('conversions') && $media->getAttribute('conversions')) {
                    app(Conversions::class)->purge($media);
                    $media->forceFill(['conversions' => null])->saveQuietly();
                }
            }
        }

        foreach ($known as $name => $media) {
            if (! isset($files[$name])) {
                $this->forgetFile($media);
            }
        }
    }

    /** Gone from the disk: out of the index (and its thumbnails), nothing else to delete. */
    private function forgetFile(Model $media): void
    {
        app(Conversions::class)->purge($media);
        method_exists($media, 'forceDeleteQuietly') ? $media->forceDeleteQuietly() : $media->deleteQuietly();
    }

    private function forgetFolder(MediaFolder $folder): void
    {
        foreach (MediaFolder::query()->where('parent_id', $folder->getKey())->get() as $child) {
            $this->forgetFolder($child);
        }

        MediaLibrary::queryWithTrashed()->where('folder_id', $folder->getKey())->get()->each(fn ($media) => $this->forgetFile($media));
        $folder->delete();
    }
}
