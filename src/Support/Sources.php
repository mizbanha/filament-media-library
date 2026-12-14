<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\SpatieMedia;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskSource;

/**
 * Several libraries side by side (`media-library.sources`). The top-level config
 * is the source called "default"; every other source is a set of overrides on
 * top of it, with a `driver` that fills in the usual ones:
 *
 *   'native'  the package's tables — under a `table_prefix`, or another `connection`
 *   'spatie'  files kept by spatie/laravel-medialibrary
 *   'custom'  your own `model` (and `storer`)
 *   'disk'    the files already on a disk, browsed in place (Support\Disk\DiskSource)
 *
 * While a source is active, config('media-library') *is* that source's config, so
 * everything in the package works on it unchanged. A chosen file of another
 * source is stored as "name:id"; the default source keeps plain ids.
 */
final class Sources
{
    /** The default source's config while another one is active. */
    private static ?array $base = null;

    private static ?string $current = null;

    /** @var \WeakMap<Model, string>|null records loaded from a non-default source */
    private static ?\WeakMap $owners = null;

    /** @var array<class-string, true> */
    private static array $watched = [];

    /** @return array<string, array<string, mixed>> the configured sources, without "default" */
    public static function configured(): array
    {
        $sources = (self::$base ?? (array) config('media-library'))['sources'] ?? [];

        return array_filter(is_array($sources) ? $sources : [], fn ($s, $name): bool => is_array($s) && is_string($name) && $name !== 'default' && preg_match('/^[a-z][a-z0-9_-]*$/', $name) === 1, ARRAY_FILTER_USE_BOTH);
    }

    /** @return list<string> "default" first */
    public static function names(): array
    {
        return ['default', ...array_keys(self::configured())];
    }

    public static function exists(?string $name): bool
    {
        return $name === null || $name === 'default' || isset(self::configured()[$name]);
    }

    /** Those the signed-in user may open (a source's `can` ability, when it has one). */
    public static function available(): array
    {
        return array_values(array_filter(self::names(), fn (string $name): bool => self::allows($name)));
    }

    public static function allows(?string $name): bool
    {
        if (! self::exists($name)) {
            return false;
        }

        $ability = $name === null || $name === 'default' ? null : (self::configured()[$name]['can'] ?? null);

        return $ability === null || Gate::allows((string) $ability);
    }

    public static function label(?string $name): string
    {
        if ($name === null || $name === 'default') {
            return (string) (self::$base['label'] ?? config('media-library.label') ?? trans('media-library::media-library.sources.default'));
        }

        $label = self::configured()[$name]['label'] ?? null;

        return is_string($label) ? $label : Str::headline($name);
    }

    /** The active source; null is the default one. */
    public static function current(): ?string
    {
        return self::$current;
    }

    public static function driver(?string $name = null): string
    {
        $name ??= self::$current;

        if ($name === null || $name === 'default') {
            return is_a((string) ((self::$base ?? (array) config('media-library'))['model'] ?? ''), SpatieMedia::class, true) ? 'spatie' : 'native';
        }

        return (string) (self::configured()[$name]['driver'] ?? 'native');
    }

    /** Make a source the active one (null / "default": back to the default). */
    public static function activate(?string $name): void
    {
        $name = $name === 'default' ? null : $name;

        if ($name === self::$current) {
            return;
        }

        if (! self::exists($name)) {
            throw new InvalidArgumentException("No media library source [{$name}].");
        }

        self::$base ??= (array) config('media-library');

        if ($name === null) {
            config(['media-library' => self::$base]);
            self::$base = null;
        } else {
            config(['media-library' => self::merged($name)]);
        }

        self::$current = $name;
        MediaLibrary::flushSchemaCache();
        MediaUsage::flush();

        self::watch(MediaLibrary::model());

        if ($name !== null && self::driver($name) === 'disk') {
            app(DiskSource::class)->prepare($name);
        }
    }

    /** The source a record was loaded from (null: the default). */
    public static function of(Model $media): ?string
    {
        return self::$owners[$media] ?? null;
    }

    /** Note the source of every record a model class loads or creates from now on. */
    public static function watch(string $class): void
    {
        if (isset(self::$watched[$class]) || ! is_a($class, Model::class, true)) {
            return;
        }

        self::$watched[$class] = true;
        $remember = function (Model $media): void {
            if (self::$current !== null) {
                self::$owners ??= new \WeakMap;
                self::$owners[$media] = self::$current;
            }
        };

        $class::retrieved($remember);
        $class::created($remember);
    }

    /**
     * Run with a source active, then put back whichever was.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function using(?string $name, Closure $callback): mixed
    {
        $previous = self::$current;
        self::activate($name);

        try {
            return $callback();
        } finally {
            self::activate($previous);
        }
    }

    /** What a field stores for a file of this source. */
    public static function encode(?string $source, int|string $id): int|string
    {
        return $source === null || $source === 'default' ? (int) $id : $source.':'.$id;
    }

    /**
     * @return array{0: string|null, 1: int|null} [source, id]; [null, null] for something that is not a file
     */
    public static function decode(mixed $value): array
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return [null, (int) $value];
        }

        if (is_string($value) && preg_match('/^([a-z][a-z0-9_-]*):(\d+)$/', $value, $m) === 1 && isset(self::configured()[$m[1]])) {
            return [$m[1], (int) $m[2]];
        }

        return [null, null];
    }

    /** @var array<string, array<string, mixed>> */
    private static array $mergedCache = [];

    /** A setting of a source without making it the active one (null: the default). */
    public static function value(?string $source, string $key, mixed $default = null): mixed
    {
        if ($source === self::$current || ($source === 'default' && self::$current === null)) {
            return config('media-library.'.$key, $default);
        }

        $config = $source === null || $source === 'default'
            ? (self::$base ?? (array) config('media-library'))
            : (self::$mergedCache[$source] ??= self::merged($source));

        return Arr::get($config, $key, $default);
    }

    /** @return array<string, mixed> a source's whole config */
    public static function merged(string $name): array
    {
        $base = self::$base ?? (array) config('media-library');
        $source = self::configured()[$name];
        $driver = (string) ($source['driver'] ?? 'native');

        $defaults = match ($driver) {
            'spatie' => ['model' => SpatieMedia::class, 'storer' => SpatieStorer::class, 'tables' => ['media' => 'library_media']],
            'disk' => DiskSource::defaults($name, $source),
            default => [],
        };

        if (is_string($source['table_prefix'] ?? null) && $source['table_prefix'] !== '') {
            $defaults['tables'] = array_map(
                fn (string $table): string => $source['table_prefix'].$table,
                array_replace(MediaLibrary::TABLES, (array) ($defaults['tables'] ?? [])),
            );
        }

        $merged = array_replace_recursive(Arr::except($base, ['sources']), $defaults, Arr::except($source, ['label', 'driver', 'can', 'table_prefix']));

        // Lists are replaced, never merged item by item.
        foreach (['conversions', 'accepted_types'] as $key) {
            if (array_key_exists($key, $source)) {
                $merged[$key] = $source[$key];
            }
        }

        return $merged + ['sources' => $base['sources'] ?? []];
    }

    /** Back to the default source and forget everything (tests). */
    public static function reset(): void
    {
        if (self::$current !== null) {
            self::activate(null);
        }

        self::$base = null;
        self::$current = null;
        self::$owners = null;
        self::$mergedCache = [];
        // A new application (tests) has a new event dispatcher: listen again.
        self::$watched = [];
        self::watch(MediaLibrary::model());
        DiskSource::forget();
    }
}
