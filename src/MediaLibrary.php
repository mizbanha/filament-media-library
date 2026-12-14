<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary;

use DateTimeInterface;
use Filament\Facades\Filament;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Locale;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\Ingest;
use Throwable;

/**
 * The one place the package touches the host application.
 *
 * Every other class asks this one for the media model, its tables and columns,
 * how to store a file, the current tenant, which locales exist and how to print
 * a date — so adapting the library to a new project is a matter of config,
 * never of editing the library.
 */
final class MediaLibrary
{
    private const RTL = ['ar', 'arc', 'ckb', 'dv', 'fa', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi'];

    public const TABLES = [
        'media' => 'media',
        'folders' => 'media_folders',
        'folder_members' => 'media_folder_members',
        'tags' => 'media_tags',
        'taggables' => 'media_taggables',
        'mediables' => 'mediables',
        'versions' => 'media_versions',
        'audits' => 'media_audits',
    ];

    /** @var array<string, list<string>> */
    private static array $columns = [];

    public static function resourcePath(string $path): string
    {
        return dirname(__DIR__).'/resources/'.ltrim($path, '/');
    }

    public static function enabled(): bool
    {
        return (bool) config('media-library.enabled', true);
    }

    // ------------------------------------------------------------------
    // Model, tables, columns
    // ------------------------------------------------------------------

    /** @return class-string<Model> */
    public static function model(): string
    {
        /** @var class-string<Model> $model */
        $model = config('media-library.model') ?: Models\Media::class;

        return $model;
    }

    /** Library queries: the media model, limited to the current tenant. @return Builder<Model> */
    public static function query(): Builder
    {
        $query = self::model()::query();

        if (self::hasColumn('tenant_id')) {
            self::scopeTenant($query);
        }

        return $query;
    }

    /** Like query(), including trashed files when there is a trash. @return Builder<Model> */
    public static function queryWithTrashed(): Builder
    {
        $query = self::query();

        return self::trashEnabled() ? $query->withTrashed() : $query;
    }

    public static function table(): string
    {
        return (new (self::model()))->getTable();
    }

    public static function tableName(string $key): string
    {
        return (string) (config("media-library.tables.{$key}") ?: (self::TABLES[$key] ?? $key));
    }

    /**
     * Whether the media table has a column. Optional features (focal point,
     * versions, licence…) switch themselves off on a host table without theirs.
     */
    public static function hasColumn(string $column): bool
    {
        $table = self::table();

        if (! isset(self::$columns[$table])) {
            try {
                self::$columns[$table] = Schema::connection((new (self::model()))->getConnectionName())->getColumnListing($table);
            } catch (Throwable) {
                return false;
            }
        }

        return in_array($column, self::$columns[$table], true);
    }

    /** The connection the library's own tables live on (`media-library.connection`; null: the default). */
    public static function connection(): ?string
    {
        $connection = config('media-library.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    public static function db(): Connection
    {
        return DB::connection(self::connection());
    }

    public static function schema(): \Illuminate\Database\Schema\Builder
    {
        return Schema::connection(self::connection());
    }

    public static function flushSchemaCache(): void
    {
        self::$columns = [];
        MediaFolder::resetSchemaCache();
        Support\AutoFolders::flush();
    }

    /** @return class-string<Model> */
    public static function userModel(): string
    {
        return (string) (config('media-library.user_model') ?: config('auth.providers.users.model') ?: 'App\\Models\\User');
    }

    public static function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(self::model()), true);
    }

    public static function trashEnabled(): bool
    {
        return (bool) config('media-library.trash.enabled', true) && self::usesSoftDeletes();
    }

    // ------------------------------------------------------------------
    // Feature switches
    // ------------------------------------------------------------------

    public static function foldersEnabled(): bool
    {
        return (bool) config('media-library.folders', true);
    }

    public static function editorEnabled(): bool
    {
        return (bool) config('media-library.editor.enabled', true);
    }

    public static function tagsEnabled(): bool
    {
        return (bool) config('media-library.tags.enabled', true) && self::tags()->available();
    }

    /** Where tags live: `tags.driver` = 'native' (the library's tables) | 'spatie' (spatie/laravel-tags) | a TagDriver class. */
    public static function tags(): Support\Tags\TagDriver
    {
        $driver = (string) config('media-library.tags.driver', 'native');

        return app(match ($driver) {
            'native' => Support\Tags\NativeTags::class,
            'spatie' => Support\Tags\SpatieTags::class,
            default => $driver,
        });
    }

    public static function versionsEnabled(): bool
    {
        return (bool) config('media-library.versions.enabled', true) && self::hasColumn('version') && self::schema()->hasTable(self::tableName('versions'));
    }

    public static function auditEnabled(): bool
    {
        return (bool) config('media-library.audit.enabled', true);
    }

    public static function focalPointEnabled(): bool
    {
        return (bool) config('media-library.focal_point', true) && self::hasColumn('focal_x');
    }

    public static function licenseEnabled(): bool
    {
        return (bool) config('media-library.license.enabled', true) && self::hasColumn('license');
    }

    public static function requireAlt(): bool
    {
        return (bool) config('media-library.require_alt', false);
    }

    // ------------------------------------------------------------------
    // Tenancy
    // ------------------------------------------------------------------

    public static function tenancyEnabled(): bool
    {
        return (bool) config('media-library.tenancy.enabled', false);
    }

    /**
     * The current tenant's key: `tenancy.resolver` (a callable) when set, else
     * Filament's current tenant. Null outside a tenant (e.g. the console).
     */
    public static function tenantId(): ?string
    {
        if (! self::tenancyEnabled()) {
            return null;
        }

        $resolver = config('media-library.tenancy.resolver');

        if (is_callable($resolver)) {
            $tenant = $resolver();
        } else {
            $tenant = class_exists(Filament::class) ? Filament::getTenant() : null;
        }

        if ($tenant instanceof Model) {
            $tenant = $tenant->getKey();
        }

        return $tenant === null ? null : (string) $tenant;
    }

    /** @param  Builder<covariant Model>  $query */
    public static function scopeTenant(Builder $query): void
    {
        if (! self::tenancyEnabled()) {
            return;
        }

        $tenant = self::tenantId();

        // No tenant in context (console, queue): no filter, so jobs and
        // commands see every row. Inside a panel there always is one.
        if ($tenant !== null) {
            $query->where($query->qualifyColumn((string) config('media-library.tenancy.column', 'tenant_id')), $tenant);
        }
    }

    // ------------------------------------------------------------------
    // Storing
    // ------------------------------------------------------------------

    /**
     * Turn an upload into a library item (see Support\Ingest: security checks,
     * duplicate check, processing, the storer, conversions, events).
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $options  per-upload choices, already allowed by config
     */
    public static function store(UploadedFile $file, array $meta, ?int $userId, ?int $folderId, array $options = []): Model
    {
        return app(Ingest::class)->store($file, $meta, $userId, $folderId, $options);
    }

    // ------------------------------------------------------------------
    // Files and URLs
    // ------------------------------------------------------------------

    public static function path(Model $media): string
    {
        if (method_exists($media, 'path')) {
            return $media->path();
        }

        $directory = (string) $media->getAttribute('directory');

        return trim(($directory !== '' ? $directory.'/' : '').$media->getAttribute('filename'), '/');
    }

    /** Whether the signed-in person may see this file: the policy's "view" and the folder's access rules. */
    public static function canView(Model $media): bool
    {
        $folderId = $media->getAttribute('folder_id');

        return Gate::allows('view', $media)
            && app(Support\FolderAccess::class)->canView($folderId === null ? null : (int) $folderId);
    }

    /** Images over `security.max_pixels` (decompression bombs) are never decoded. */
    public static function tooManyPixels(string $binary): bool
    {
        $max = (int) config('media-library.security.max_pixels', 0);
        $size = @getimagesizefromstring($binary);

        return $max > 0 && $size !== false && $max < $size[0] * $size[1];
    }

    public static function isPrivate(Model $media): bool
    {
        return self::hasColumn('visibility') && $media->getAttribute('visibility') === 'private';
    }

    /** The file's public URL — or, for a private file, a signed one that expires. */
    public static function url(Model $media): ?string
    {
        if (self::isPrivate($media)) {
            return self::signedFileUrl($media);
        }

        if (method_exists($media, 'url')) {
            return $media->url();
        }

        return self::diskUrl((string) $media->getAttribute('disk'), self::path($media), $media);
    }

    public static function signedFileUrl(Model $media, ?string $conversion = null): string
    {
        return URL::temporarySignedRoute(
            'media-library.file',
            now()->addMinutes((int) config('media-library.private.url_ttl', 30)),
            array_filter(['media' => $media->getKey(), 'conversion' => $conversion, 'source' => Support\Sources::of($media)]),
        );
    }

    /**
     * The record a field stored: an id of the default source, or "source:id".
     */
    public static function resolve(mixed $value): ?Model
    {
        if ($value instanceof Model) {
            return $value;
        }

        [$source, $id] = Support\Sources::decode($value);

        return $id === null ? null : Support\Sources::using($source, fn (): ?Model => self::query()->find($id));
    }

    /**
     * Records for stored values, in their order, missing ones left out.
     *
     * @param  iterable<mixed>  $values
     * @return array<int|string, Model> keyed by the stored value
     */
    public static function resolveMany(iterable $values): array
    {
        $bySource = [];

        foreach ($values as $value) {
            [$source, $id] = Support\Sources::decode($value);

            if ($id !== null) {
                $bySource[$source ?? ''][] = $id;
            }
        }

        $found = [];

        foreach ($bySource as $source => $ids) {
            Support\Sources::using($source === '' ? null : (string) $source, function () use ($ids, $source, &$found): void {
                foreach (self::query()->whereKey(array_values(array_unique($ids)))->get() as $media) {
                    $found[Support\Sources::encode($source === '' ? null : (string) $source, $media->getKey())] = $media;
                }
            });
        }

        $out = [];

        foreach ($values as $value) {
            [$source, $id] = Support\Sources::decode($value);
            $key = $id === null ? null : Support\Sources::encode($source, $id);

            if ($key !== null && isset($found[$key])) {
                $out[$key] = $found[$key];
            }
        }

        return $out;
    }

    public static function diskUrl(string $disk, string $path, ?Model $media = null): ?string
    {
        try {
            $url = Storage::disk($disk)->url($path);
        } catch (Throwable) {
            return null;
        }

        // A replaced or edited file gets a new name anyway; ?v= also beats CDN
        // caches of conversions, whose names stay put.
        $version = $media !== null && self::hasColumn('version') ? (int) $media->getAttribute('version') : 1;

        return $version > 1 ? $url.(str_contains($url, '?') ? '&' : '?').'v='.$version : $url;
    }

    /**
     * A named conversion's URL ('thumb', 'medium', …, a curation, or 'poster').
     * Falls back to the original image while the conversion is not ready, and
     * to null for a file that has none (a PDF without a poster).
     */
    public static function conversionUrl(Model $media, string $name, bool $fallback = true): ?string
    {
        // Spatie mode: Spatie knows its own conversions.
        if (method_exists($media, 'libraryConversionUrl')) {
            return $media->libraryConversionUrl($name) ?? ($fallback && self::isImage($media) ? self::url($media) : null);
        }

        $path = Support\Conversions::path($media, $name);

        if ($path !== null) {
            return self::isPrivate($media)
                ? self::signedFileUrl($media, $name)
                : self::diskUrl((string) $media->getAttribute('disk'), $path, $media);
        }

        return $fallback && self::isImage($media) ? self::url($media) : null;
    }

    /** What a grid, picker or table shows: the thumbnail, a poster, or nothing. */
    public static function thumbnailUrl(Model $media): ?string
    {
        return self::conversionUrl($media, 'thumb', false)
            ?? self::conversionUrl($media, 'poster', false)
            ?? (self::isImage($media)
                // No thumbnail yet (a file found on a disk source): rendered on the fly, then cached.
                ? (Support\Sources::value(Support\Sources::of($media), 'render.thumbnails') && in_array((string) $media->getAttribute('mime_type'), ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'], true)
                    ? self::renderUrl($media, ['w' => 400, 'h' => 400, 'fit' => 'crop'])
                    : self::url($media))
                : null);
    }

    /** "url 320w, url 640w, …" for <img srcset>, in the first responsive format. */
    public static function srcset(Model $media, ?string $format = null): string
    {
        if (method_exists($media, 'librarySrcset')) {
            return $media->librarySrcset();
        }

        return implode(', ', array_map(
            fn (array $variant): string => self::diskUrl((string) $media->getAttribute('disk'), $variant['path'], $media).' '.$variant['width'].'w',
            Support\Conversions::responsive($media, $format),
        ));
    }

    /**
     * A signed URL that renders the image on the fly (Http\RenderController):
     * w, h, fit (crop|contain|fill), fm (webp|avif|jpeg|png), q, blur.
     *
     * @param  array<string, scalar>  $params
     */
    public static function renderUrl(Model $media, array $params): string
    {
        ksort($params);
        $route = array_filter([
            'media' => $media->getAttribute('uuid') ?: $media->getKey(),
            'params' => implode(',', array_map(fn ($k, $v): string => $k.'-'.$v, array_keys($params), $params)),
            'source' => Support\Sources::of($media),
        ]);

        // A private file's rendition link expires like the file's own.
        return self::isPrivate($media)
            ? URL::temporarySignedRoute('media-library.render', now()->addMinutes((int) config('media-library.private.url_ttl', 30)), $route)
            : URL::signedRoute('media-library.render', $route);
    }

    /** What the editor sees as the file's name. */
    public static function label(Model $media): string
    {
        return (string) ($media->getAttribute('title') ?: $media->getAttribute('original_filename') ?: $media->getAttribute('filename'));
    }

    public static function altText(Model $media, ?string $locale = null): string
    {
        if ($locale !== null && self::isTranslatable($media, 'alt_text')) {
            return (string) $media->getTranslation('alt_text', $locale, false);
        }

        return (string) $media->getAttribute('alt_text');
    }

    // ------------------------------------------------------------------
    // Kinds of file
    // ------------------------------------------------------------------

    /** image | vector | video | audio | pdf | document | spreadsheet | archive | text | other */
    public static function kind(Model|string $media): string
    {
        $mime = strtolower($media instanceof Model ? (string) $media->getAttribute('mime_type') : $media);

        return match (true) {
            $mime === 'image/svg+xml' => 'vector',
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            $mime === 'application/pdf' => 'pdf',
            in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/x-rar-compressed', 'application/vnd.rar', 'application/x-7z-compressed', 'application/gzip', 'application/x-tar'], true) => 'archive',
            str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel') || $mime === 'text/csv' => 'spreadsheet',
            str_contains($mime, 'word') || str_contains($mime, 'presentation') || str_contains($mime, 'powerpoint') || str_contains($mime, 'opendocument') || $mime === 'application/rtf' => 'document',
            str_starts_with($mime, 'text/') || $mime === 'application/json' => 'text',
            default => 'other',
        };
    }

    public static function kindIcon(string $kind): string
    {
        return match ($kind) {
            'image', 'vector' => 'heroicon-o-photo',
            'video' => 'heroicon-o-film',
            'audio' => 'heroicon-o-musical-note',
            'pdf' => 'heroicon-o-document-text',
            'spreadsheet' => 'heroicon-o-table-cells',
            'archive' => 'heroicon-o-archive-box',
            'text' => 'heroicon-o-document',
            default => 'heroicon-o-paper-clip',
        };
    }

    /** Shown as a picture: raster images and SVG. */
    public static function isImage(Model $media): bool
    {
        return in_array(self::kind($media), ['image', 'vector'], true);
    }

    /** Raster images the editor can open (not SVG, not animated GIF). */
    public static function isEditable(Model $media): bool
    {
        return self::editorEnabled()
            && in_array((string) $media->getAttribute('mime_type'), ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true);
    }

    /** @return array{0: float, 1: float} fractions of width and height; the centre when unset */
    public static function focalPoint(Model $media): array
    {
        if (! self::hasColumn('focal_x') || $media->getAttribute('focal_x') === null) {
            return [0.5, 0.5];
        }

        return [(float) $media->getAttribute('focal_x'), (float) $media->getAttribute('focal_y')];
    }

    // ------------------------------------------------------------------
    // Records around a file
    // ------------------------------------------------------------------

    public static function folder(Model $media): ?MediaFolder
    {
        $id = $media->getAttribute('folder_id');

        return $id === null ? null : MediaFolder::query()->find($id);
    }

    public static function isTranslatable(Model $media, string $attribute): bool
    {
        return method_exists($media, 'getTranslatableAttributes')
            && in_array($attribute, $media->getTranslatableAttributes(), true);
    }

    public static function creatorName(Model $media): ?string
    {
        if (! method_exists($media, 'creator')) {
            return null;
        }

        $creator = $media->getRelationValue('creator');

        return $creator?->getAttribute('name');
    }

    // ------------------------------------------------------------------
    // Languages and dates
    // ------------------------------------------------------------------

    /**
     * The languages title / alt text / caption are edited in. One entry (the
     * application locale) unless translations are on AND the model stores
     * those attributes as translations — otherwise a second tab would only
     * overwrite the first.
     *
     * @return array<string, array{native: string, dir: string}>
     */
    public static function locales(): array
    {
        $app = app()->getLocale();

        if (! config('media-library.translations.enabled', true) || ! self::isTranslatable(new (self::model()), 'title')) {
            return [$app => self::describeLocale($app, [])];
        }

        $locales = config('media-library.translations.locales');

        if (is_callable($locales)) {
            $locales = $locales();
        }

        if (! is_array($locales) || $locales === []) {
            $locales = config('laravellocalization.supportedLocales');
        }

        if (! is_array($locales) || $locales === []) {
            $locales = [$app];
        }

        $out = [];

        foreach ($locales as $key => $value) {
            [$code, $given] = is_int($key) ? [(string) $value, []] : [(string) $key, (array) $value];
            $out[$code] = self::describeLocale($code, $given);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{native: string, dir: string}
     */
    private static function describeLocale(string $code, array $given): array
    {
        $native = $given['native'] ?? null;

        if (! is_string($native) || $native === '') {
            $native = class_exists(Locale::class) ? (string) Locale::getDisplayLanguage($code, $code) : '';
            $native = $native !== '' && $native !== $code ? mb_convert_case($native, MB_CASE_TITLE) : strtoupper($code);
        }

        // mcamara/laravel-localization describes the script rather than the direction.
        $dir = $given['dir'] ?? match ($given['script'] ?? null) {
            'Arab', 'Hebr', 'Thaa', 'Syrc' => 'rtl',
            null => null,
            default => 'ltr',
        };
        $dir ??= self::isRtl($code) ? 'rtl' : 'ltr';

        return ['native' => $native, 'dir' => $dir];
    }

    public static function isRtl(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();

        return in_array(strtolower((string) preg_split('/[-_]/', $locale)[0]), self::RTL, true);
    }

    public static function formatDate(mixed $date): string
    {
        if ($date === null) {
            return '—';
        }

        $formatter = config('media-library.date_formatter');

        if (is_callable($formatter)) {
            $format = config('media-library.date_format');

            return (string) ($format === null ? $formatter($date) : $formatter($date, $format));
        }

        return ($date instanceof DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date))->format('Y-m-d H:i');
    }

    // ------------------------------------------------------------------
    // Accepted types
    // ------------------------------------------------------------------

    /**
     * Accepted types as a list: MIME types ('image/png'), wildcards ('image/*'),
     * extensions ('.pdf'), or ['*'] for anything.
     *
     * @param  string|list<string>|null  $types  defaults to `accepted_types`
     * @return list<string>
     */
    public static function acceptedTypes(string|array|null $types = null): array
    {
        $types ??= config('media-library.accepted_types', '*');
        $types = is_array($types) ? $types : explode(',', (string) $types);

        $types = array_values(array_unique(array_filter(array_map(function ($type): string {
            $type = strtolower(trim((string) $type));

            // A bare extension ("pdf") is written the way <input accept> wants it.
            return $type !== '' && $type !== '*' && ! str_contains($type, '/') && ! str_starts_with($type, '.') ? '.'.$type : $type;
        }, $types))));

        return $types === [] || in_array('*', $types, true) ? ['*'] : $types;
    }

    /**
     * For <input accept>: empty means anything.
     *
     * @param  list<string>|null  $types
     */
    public static function acceptAttribute(?array $types = null): string
    {
        $types = self::acceptedTypes($types);

        return $types === ['*'] ? '' : implode(',', $types);
    }

    /**
     * Whether a file with this (real) MIME type and extension may be uploaded.
     *
     * @param  list<string>|null  $types  defaults to `accepted_types`
     */
    public static function accepts(string $mimeType, string $extension, ?array $types = null): bool
    {
        $mimeType = strtolower($mimeType);
        $extension = '.'.ltrim(strtolower($extension), '.');

        foreach (self::acceptedTypes($types) as $type) {
            if ($type === '*'
                || $type === $mimeType
                || $type === $extension
                || (str_ends_with($type, '/*') && str_starts_with($mimeType, substr($type, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * "JPEG, PNG, WebP" — for the hints shown to the person uploading.
     *
     * @param  list<string>|null  $types
     */
    public static function acceptedLabel(?array $types = null): ?string
    {
        $types = self::acceptedTypes($types);

        if ($types === ['*']) {
            return null;
        }

        return implode('، ', array_map(function (string $type): string {
            return match (true) {
                str_starts_with($type, '.') => strtoupper(substr($type, 1)),
                str_ends_with($type, '/*') => ucfirst(substr($type, 0, -2)),
                $type === 'image/svg+xml' => 'SVG',
                default => strtoupper((string) preg_replace('/^.*\/(x-)?/', '', $type)),
            };
        }, $types));
    }

    public static function maxSizeKb(): int
    {
        return (int) config('media-library.max_size_kb', 10240);
    }
}
