<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;

/**
 * Folders made by the library for what a file is uploaded to (`auto_folders.mode`):
 *
 *   'model'      Posts/
 *   'record'     Posts/My first post/
 *   'collection' Posts/My first post/Gallery/
 *
 * A folder is made when someone opens the library from a field of that record,
 * never just because a form was shown. On a create page there is no record yet:
 * uploads land in the model's folder and move into the record's once it is saved.
 * Each folder keeps what it belongs to in `auto_key`, so a renamed record keeps
 * its folder, and media-library:prune removes auto folders left empty.
 */
final class AutoFolders
{
    public const MODES = ['model', 'record', 'collection'];

    private static ?bool $column = null;

    public static function enabled(): bool
    {
        return MediaLibrary::foldersEnabled() && self::mode() !== null && self::hasColumn();
    }

    /** The configured mode, or the field's own; null when off. */
    public static function mode(string|bool|null $override = null): ?string
    {
        $mode = $override ?? config('media-library.auto_folders.mode', false);

        if ($mode === true) {
            $mode = 'record';
        }

        return in_array($mode, self::MODES, true) ? $mode : null;
    }

    /**
     * What a field hands the library to open (encrypted: it travels through the browser).
     */
    public static function token(string $class, ?Model $record, ?string $collection, string|bool|null $mode = null): ?string
    {
        if (! MediaLibrary::foldersEnabled() || ! self::hasColumn() || ($mode = self::mode($mode)) === null || ! is_a($class, Model::class, true)) {
            return null;
        }

        return encrypt([
            'class' => $class,
            'key' => $record?->exists ? $record->getKey() : null,
            'collection' => $collection,
            'mode' => $mode,
        ]);
    }

    /** The folder a token stands for, made when missing; null when the token is not valid. */
    public function resolve(string $token): ?int
    {
        try {
            $spec = decrypt($token);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($spec) || ! is_string($spec['class'] ?? null) || ! is_a($spec['class'], Model::class, true)) {
            return null;
        }

        $record = $spec['key'] !== null ? $spec['class']::query()->find($spec['key']) : null;

        return $this->folderFor($spec['class'], $record, $spec['collection'] ?? null, (string) $spec['mode']);
    }

    /** Model / record / collection folders down to what the mode asks for. */
    public function folderFor(string $class, ?Model $record, ?string $collection, string $mode): int
    {
        $morph = $record?->getMorphClass() ?? (new $class)->getMorphClass();
        $folder = $this->ensure($morph, self::modelLabel($class), null);

        if ($record !== null && in_array($mode, ['record', 'collection'], true)) {
            $folder = $this->ensure($morph.':'.$record->getKey(), self::recordLabel($record), $folder);

            if ($mode === 'collection' && filled($collection)) {
                $folder = $this->ensure($morph.':'.$record->getKey().':'.$collection, self::collectionLabel((string) $collection), $folder);
            }
        }

        return $folder;
    }

    /**
     * After a create page saves: the chosen files still in the model's own folder
     * (uploaded before the record existed) move into the record's.
     *
     * @param  list<int>  $ids
     */
    public function adopt(Model $record, array $ids, ?string $collection, string|bool|null $mode = null): void
    {
        if ($ids === [] || ! MediaLibrary::foldersEnabled() || ! self::hasColumn() || ! in_array($mode = self::mode($mode), ['record', 'collection'], true)) {
            return;
        }

        $modelFolder = MediaFolder::query()->where('auto_key', $record->getMorphClass())->value('id');

        if ($modelFolder === null) {
            return;
        }

        $target = $this->folderFor($record::class, $record, $collection, $mode);

        MediaLibrary::query()->whereKey($ids)->where('folder_id', $modelFolder)->update(['folder_id' => $target]);
    }

    /** A record was renamed: so is its folder. */
    public function renamed(Model $record): void
    {
        if (! self::hasColumn() || ! config('media-library.auto_folders.sync_name', true)) {
            return;
        }

        MediaFolder::query()->where('auto_key', $record->getMorphClass().':'.$record->getKey())
            ->get()->each(fn (MediaFolder $f) => $f->update(['name' => self::recordLabel($record)]));
    }

    /** A record was deleted for good: `auto_folders.on_delete` = keep | delete_empty | trash. */
    public function deleted(Model $record): void
    {
        $action = (string) config('media-library.auto_folders.on_delete', 'keep');

        if (! self::hasColumn() || $action === 'keep') {
            return;
        }

        $prefix = $record->getMorphClass().':'.$record->getKey();
        $folders = MediaFolder::query()->where(fn ($q) => $q->where('auto_key', $prefix)->orWhere('auto_key', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix).':%'))
            ->orderByDesc('id')->get();

        foreach ($folders as $folder) {
            $files = MediaLibrary::query()->where('folder_id', $folder->getKey());

            if ($action === 'trash' && MediaLibrary::trashEnabled()) {
                $files->get()->each->delete();
            }

            if (! $files->exists() && ! MediaFolder::query()->where('parent_id', $folder->getKey())->exists()) {
                $folder->delete();
            }
        }
    }

    /** Auto folders older than a day with nothing in them (media-library:prune). */
    public function pruneEmpty(): int
    {
        if (! self::hasColumn()) {
            return 0;
        }

        $removed = 0;

        // Deepest first, so a parent emptied by its child goes in the same run.
        foreach (MediaFolder::query()->withoutGlobalScopes()->whereNotNull('auto_key')->where('created_at', '<', now()->subDay())->orderByDesc('id')->get() as $folder) {
            $empty = ! MediaLibrary::queryWithTrashed()->withoutGlobalScopes()->where('folder_id', $folder->getKey())->exists()
                && ! MediaFolder::query()->withoutGlobalScopes()->where('parent_id', $folder->getKey())->exists();

            if ($empty) {
                $folder->delete();
                $removed++;
            }
        }

        return $removed;
    }

    public static function modelLabel(string $class): string
    {
        if (method_exists($class, 'mediaLibraryFolderLabel')) {
            return (string) $class::mediaLibraryFolderLabel();
        }

        return (string) (config('media-library.auto_folders.labels.'.$class) ?? Str::headline(Str::pluralStudly(class_basename($class))));
    }

    public static function recordLabel(Model $record): string
    {
        if (method_exists($record, 'mediaLibraryFolderName')) {
            return self::clean((string) $record->mediaLibraryFolderName());
        }

        $attribute = config('media-library.auto_folders.title');

        foreach (array_filter([$attribute, 'name', 'title', 'label', 'slug']) as $column) {
            $value = $record->getAttribute((string) $column);

            if (is_array($value)) {
                $value = $value[app()->getLocale()] ?? reset($value);
            }

            if (filled($value) && is_scalar($value)) {
                return self::clean((string) $value).' #'.$record->getKey();
            }
        }

        return '#'.$record->getKey();
    }

    public static function collectionLabel(string $collection): string
    {
        return Str::headline((string) preg_replace('/_id$/', '', $collection));
    }

    private function ensure(string $key, string $name, ?int $parent): int
    {
        $existing = MediaFolder::query()->where('auto_key', $key)->first();

        if ($existing !== null) {
            return (int) $existing->getKey();
        }

        return (int) MediaFolder::query()->create([
            'auto_key' => $key,
            'name' => $name,
            'parent_id' => $parent,
            'created_by' => auth()->id(),
        ])->getKey();
    }

    private static function clean(string $name): string
    {
        return Str::limit(trim((string) preg_replace('/[\/\\\\]+|\s+/u', ' ', $name)), 120, '…');
    }

    private static function hasColumn(): bool
    {
        return self::$column ??= MediaLibrary::schema()->hasColumn(MediaLibrary::tableName('folders'), 'auto_key');
    }

    /** Tests and migrations change the schema mid-process. */
    public static function flush(): void
    {
        self::$column = null;
    }
}
