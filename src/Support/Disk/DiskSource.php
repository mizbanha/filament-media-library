<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Disk;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\UploadGuard;
use Throwable;

/**
 * A source (`driver` => 'disk') that is the files already on a disk: folders are
 * its directories, every file is in the library as it is, and what the library
 * does — upload, rename, move, delete — happens to the files themselves.
 *
 * The listing is kept in an index so search, filters and pickers work as anywhere
 * else. `metadata` says where that index and the files' details live:
 *
 *   'none'     a SQLite file under storage/ — nothing in the project's database;
 *              titles, alt text and tags stay on this server's index
 *   'sidecar'  the same index, and every file's details also in a hidden
 *              ".{name}.json" next to it, so they travel with the disk
 *   'indexed'  the package's tables in the project's database (`table_prefix`,
 *              default "{source}_"), for several servers sharing one library
 *
 * Folders are re-read from the disk when opened (at most every `sync_ttl`
 * seconds); `php artisan media-library:sync {source}` reads the whole disk.
 * Thumbnails go to one hidden ".media-library" directory at the root.
 */
final class DiskSource
{
    public const DERIVED = '.media-library';

    /** While the index is being read from the disk, the disk is not written to. */
    public static bool $syncing = false;

    /** @var array<string, true> sources whose index exists */
    private static array $prepared = [];

    /**
     * The config a disk source runs with (the source's own keys still win).
     *
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public static function defaults(string $name, array $source): array
    {
        $metadata = in_array($source['metadata'] ?? 'none', ['none', 'sidecar', 'indexed'], true) ? (string) ($source['metadata'] ?? 'none') : 'none';
        $prefix = $source['table_prefix'] ?? $name.'_';

        return [
            'model' => Media::class,
            'storer' => DiskStorer::class,
            'disk' => (string) ($source['disk'] ?? 'public'),
            'directory' => '',
            'connection' => $metadata === 'indexed' ? ($source['connection'] ?? null) : self::connectionName($name),
            'tables' => $metadata === 'indexed' ? array_map(fn (string $t): string => $prefix.$t, MediaLibrary::TABLES) : [],
            'derived_directory' => trim(trim((string) ($source['root'] ?? ''), '/').'/'.self::DERIVED, '/'),
            // The files are the disk owner's: stored as uploaded, one copy each.
            'processing' => ['format' => 'original', 'optimize' => false, 'allow_override' => false],
            'versions' => ['enabled' => false],
            'tenancy' => ['enabled' => false],
            'duplicates' => 'allow',
            'folders' => true,
            // Files found on the disk have no thumbnails yet: they are rendered when first shown.
            'render' => ['thumbnails' => true],
            'disk_source' => [
                'name' => $name,
                'root' => trim((string) ($source['root'] ?? ''), '/'),
                'metadata' => $metadata,
                'visibility' => ($source['private'] ?? false) ? 'private' : 'public',
                'sync_ttl' => (int) ($source['sync_ttl'] ?? 30),
            ],
        ];
    }

    public static function active(): bool
    {
        return is_array(config('media-library.disk_source'));
    }

    /** @return array{name: string, root: string, metadata: string, visibility: string, sync_ttl: int} */
    public static function config(): array
    {
        return (array) config('media-library.disk_source');
    }

    public static function connectionName(string $name): string
    {
        return 'media-library-'.$name;
    }

    /** Forget which indexes were checked (tests). */
    public static function forget(): void
    {
        self::$prepared = [];

        // Let go of the index files (Windows keeps an open file locked).
        foreach (array_keys((array) config('database.connections')) as $connection) {
            if (str_starts_with((string) $connection, 'media-library-')) {
                DB::purge((string) $connection);
            }
        }
    }

    /** The index's connection and tables, made on first use (the source is active). */
    public function prepare(string $name): void
    {
        $connection = MediaLibrary::connection();

        if ($connection === self::connectionName($name)) {
            $file = storage_path('media-library/'.$name.'.sqlite');

            if (! file_exists($file)) {
                File::ensureDirectoryExists(dirname($file));
                touch($file);
                unset(self::$prepared[$name]);
                DB::purge($connection);
            }

            if (config("database.connections.{$connection}") === null) {
                config(["database.connections.{$connection}" => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
            }
        }

        if (isset(self::$prepared[$name])) {
            return;
        }

        // A private SQLite index builds itself; tables in the project's database need
        // `php artisan media-library:sources --migrate`, like any migration.
        if ($connection === self::connectionName($name) && ! MediaLibrary::schema()->hasTable(MediaLibrary::table())) {
            self::migrate();
        }

        self::$prepared[$name] = true;
    }

    /** Run the package migrations for the active source (they are idempotent). */
    public static function migrate(): void
    {
        $manager = DB::getFacadeRoot();
        $previous = $manager->getDefaultConnection();
        $manager->setDefaultConnection(MediaLibrary::connection() ?? $previous);

        try {
            foreach (glob(dirname(__DIR__, 3).'/database/migrations/*.php') ?: [] as $file) {
                (require $file)->up();
            }
        } finally {
            $manager->setDefaultConnection($previous);
            MediaLibrary::flushSchemaCache();
        }
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('media-library.disk'));
    }

    /** The directory of a folder (root + its names down from the top). */
    public static function directoryOf(?int $folderId): string
    {
        $names = [];

        for ($folder = $folderId === null ? null : MediaFolder::query()->find($folderId); $folder !== null; $folder = $folder->parent_id ? MediaFolder::query()->find($folder->parent_id) : null) {
            $name = (string) $folder->name;
            // A name like ".." would leave the root (and deleting it would wipe the root's parent).
            abort_if(in_array($name, ['', '.', '..'], true) || preg_match('#[\\\\/]#', $name), 422);
            array_unshift($names, $name);
        }

        return trim(self::config()['root'].'/'.implode('/', $names), '/');
    }

    /** A free file name in a directory, from what the person called it. */
    public static function freeName(string $directory, string $name, ?string $except = null): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (UploadGuard::isExecutable($extension)) {
            // A rename to "x.php" keeps the file's own extension instead.
            $extension = $except !== null ? strtolower(pathinfo($except, PATHINFO_EXTENSION)) : '';
            $extension = UploadGuard::isExecutable($extension) ? '' : $extension;
        }

        $stem = Str::slug(pathinfo($name, PATHINFO_FILENAME), '-', null) ?: 'file';
        $disk = self::disk();

        for ($i = 0; ; $i++) {
            $candidate = $stem.($i > 0 ? '-'.$i : '').($extension !== '' ? '.'.$extension : '');
            $path = ltrim($directory.'/'.$candidate, '/');

            if ($path === $except || ! $disk->exists($path)) {
                return $candidate;
            }
        }
    }

    // ------------------------------------------------------------------
    // What the library does, done to the files (model events)
    // ------------------------------------------------------------------

    /** A file moved to another folder or renamed: so is the file on the disk. */
    public function relocate(Model $media): void
    {
        if (! $media->exists || ! ($media->isDirty('folder_id') || $media->isDirty('original_filename'))) {
            return;
        }

        $from = MediaLibrary::path($media);
        $directory = self::directoryOf($media->getAttribute('folder_id') === null ? null : (int) $media->getAttribute('folder_id'));
        $filename = $media->isDirty('original_filename')
            ? self::freeName($directory, (string) $media->getAttribute('original_filename'), $from)
            : (string) $media->getAttribute('filename');
        $to = ltrim($directory.'/'.$filename, '/');

        if ($to === $from) {
            return;
        }

        if (self::disk()->exists($to)) {
            $filename = self::freeName($directory, $filename);
            $to = ltrim($directory.'/'.$filename, '/');
        }

        self::disk()->move($from, $to);
        $this->moveSidecar($from, $to);
        $media->setAttribute('directory', $directory !== '' ? $directory : null);
        $media->setAttribute('filename', $filename);
    }

    public function folderCreated(MediaFolder $folder): void
    {
        self::disk()->makeDirectory(self::directoryOf((int) $folder->getKey()));
    }

    /** A folder renamed or moved: its whole directory moves, and every file under it. */
    public function folderChanged(MediaFolder $folder): void
    {
        if (! $folder->isDirty('name') && ! $folder->isDirty('parent_id')) {
            return;
        }

        $old = trim(self::directoryOf($folder->getOriginal('parent_id') === null ? null : (int) $folder->getOriginal('parent_id')).'/'.$folder->getOriginal('name'), '/');
        $parent = trim(self::directoryOf($folder->parent_id === null ? null : (int) $folder->parent_id), '/');
        $new = trim($parent.'/'.$folder->name, '/');
        $disk = self::disk();

        foreach ($disk->allFiles($old) as $file) {
            $disk->move($file, $new.substr($file, strlen($old)));
        }

        $disk->deleteDirectory($old);
        $disk->makeDirectory($new);

        foreach (MediaLibrary::queryWithTrashed()->where(fn ($q) => $q->where('directory', $old)->orWhere('directory', 'like', str_replace(['%', '_'], ['\%', '\_'], $old).'/%'))->get() as $media) {
            $media->forceFill(['directory' => $new.substr((string) $media->getAttribute('directory'), strlen($old))])->saveQuietly();
        }
    }

    /** Only an empty folder is deleted (the library asks); files left in the trash go to the root. */
    public function folderDeleting(MediaFolder $folder): void
    {
        $directory = self::directoryOf((int) $folder->getKey());

        foreach (MediaLibrary::queryWithTrashed()->where('directory', $directory)->get() as $media) {
            $media->forceFill(['folder_id' => null]);
            $this->relocate($media);
            $media->saveQuietly();
        }

        self::disk()->deleteDirectory($directory);
    }

    // ------------------------------------------------------------------
    // Sidecar files: ".{name}.json" next to each file
    // ------------------------------------------------------------------

    public const SIDECAR_FIELDS = ['title', 'alt_text', 'caption', 'description', 'transcript', 'credit', 'license', 'focal_x', 'focal_y', 'is_active'];

    public static function sidecarPath(string $path): string
    {
        $directory = trim(dirname($path), './');

        return ltrim($directory.'/.'.basename($path).'.json', '/');
    }

    public function writeSidecar(Model $media): void
    {
        if (self::config()['metadata'] !== 'sidecar') {
            return;
        }

        $data = [];

        foreach (self::SIDECAR_FIELDS as $field) {
            if (! MediaLibrary::hasColumn($field)) {
                continue;
            }

            $value = MediaLibrary::isTranslatable($media, $field) ? $media->getTranslations($field) : $media->getAttribute($field);

            if ($value !== null && $value !== [] && $value !== '') {
                $data[$field] = $value;
            }
        }

        if (MediaLibrary::tagsEnabled() && ($tags = MediaLibrary::tags()->namesOf($media)) !== []) {
            $data['tags'] = $tags;
        }

        $path = self::sidecarPath(MediaLibrary::path($media));
        $data === []
            ? self::disk()->delete($path)
            : self::disk()->put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** A file's details from its sidecar, onto its (new) index record. */
    public function readSidecar(Model $media): void
    {
        if (self::config()['metadata'] !== 'sidecar') {
            return;
        }

        try {
            $data = json_decode((string) self::disk()->get(self::sidecarPath(MediaLibrary::path($media))), true);
        } catch (Throwable) {
            return;
        }

        if (! is_array($data)) {
            return;
        }

        foreach (self::SIDECAR_FIELDS as $field) {
            if (array_key_exists($field, $data) && MediaLibrary::hasColumn($field)) {
                $media->setAttribute($field, $data[$field]);
            }
        }

        $media->saveQuietly();

        if (MediaLibrary::tagsEnabled() && is_array($data['tags'] ?? null)) {
            MediaLibrary::tags()->sync($media, array_values(array_map('strval', $data['tags'])));
        }
    }

    public function deleteSidecar(Model $media): void
    {
        self::disk()->delete(self::sidecarPath(MediaLibrary::path($media)));
    }

    private function moveSidecar(string $from, string $to): void
    {
        $disk = self::disk();

        if ($disk->exists(self::sidecarPath($from))) {
            $disk->move(self::sidecarPath($from), self::sidecarPath($to));
        }
    }
}
