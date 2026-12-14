<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * Where a media file is used — the answer the library needs before it lets
 * anyone delete one.
 *
 * Relying on the foreign keys alone is not enough: most are restrictOnDelete
 * (a raw database error), but some are cascadeOnDelete (deleting a banner's
 * image would silently delete the banner) or nullOnDelete (the page quietly
 * loses its picture). So every reference is found up front and a used file is
 * simply not deletable.
 *
 * The referencing columns are read from the schema rather than listed by hand,
 * so a table added later is covered without anyone remembering this class.
 */
final class MediaUsage
{
    /** @var list<array{table: string, column: string}>|null */
    private static ?array $columns = null;

    /**
     * Each place the file is used, with how many rows.
     *
     * @return list<array{table: string, column: string, count: int}>
     */
    public static function for(Model $media): array
    {
        $id = (int) $media->getKey();
        $usages = [];
        $mediables = MediaLibrary::tableName('mediables');

        foreach (self::referencingColumns() as $ref) {
            // Attachments through HasMediaLibrary: one line per kind of record.
            if ($ref['table'] === $mediables) {
                foreach (MediaLibrary::db()->table($mediables)->where('media_id', $id)->selectRaw('mediable_type, count(*) as c')->groupBy('mediable_type')->get() as $row) {
                    $usages[] = ['table' => (string) $row->mediable_type, 'column' => 'mediable', 'count' => (int) $row->c];
                }

                continue;
            }

            $count = DB::table($ref['table'])->where($ref['column'], $id)->count();

            if ($count > 0) {
                $usages[] = ['table' => $ref['table'], 'column' => $ref['column'], 'count' => $count];
            }
        }

        $settings = self::settingsUsing($id);

        if ($settings > 0) {
            $usages[] = ['table' => 'settings', 'column' => 'value', 'count' => $settings];
        }

        return $usages;
    }

    public static function isUsed(Model $media): bool
    {
        return self::for($media) !== [];
    }

    /**
     * Readable lines for the details panel, e.g. "Banners (2)".
     *
     * @return list<string>
     */
    public static function describe(Model $media): array
    {
        return array_map(function (array $usage): string {
            $table = $usage['column'] === 'mediable'
                ? Str::snake(Str::pluralStudly(class_basename(Relation::getMorphedModel($usage['table']) ?? $usage['table'])))
                : $usage['table'];
            $key = "media-library::media-library.usage_tables.{$table}";
            $label = trans($key);

            return ($label === $key ? Str::headline($table) : $label).' ('.$usage['count'].')';
        }, self::for($media));
    }

    /**
     * @return list<array{table: string, column: string}>
     */
    public static function referencingColumns(): array
    {
        if (self::$columns !== null) {
            return self::$columns;
        }

        // The schema only changes when a migration runs, so the answer is cached
        // under the latest migration: a deploy that adds a reference to media
        // gets a fresh list on its first request, never a stale one.
        $version = (string) (DB::table('migrations')->max('id') ?? '0');

        // The library's own bookkeeping (versions, tags) is not a use.
        $own = [MediaLibrary::tableName('versions'), MediaLibrary::tableName('taggables')];

        return self::$columns = array_values(array_filter(
            Cache::rememberForever("media-library-usage-columns:{$version}", fn (): array => self::discover()),
            fn (array $ref): bool => ! in_array($ref['table'], $own, true),
        ));
    }

    /**
     * @return list<array{table: string, column: string}>
     */
    private static function discover(): array
    {
        $connection = DB::connection();

        // Foreign keys never cross databases: a library on its own connection has none to find here.
        if (MediaLibrary::connection() !== null && MediaLibrary::connection() !== $connection->getName()) {
            return [];
        }

        // MySQL/MariaDB: one query against this database only. The generic path
        // below lists every database on the server and asks each table in turn,
        // which on a shared server meant thousands of tables and seconds per call.
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return array_values(collect(DB::select(
                'SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? ORDER BY TABLE_NAME, COLUMN_NAME',
                [MediaLibrary::table()],
            ))
                ->map(fn (object $row): array => ['table' => (string) ((array) $row)['t'], 'column' => (string) ((array) $row)['c']])
                ->unique(fn (array $ref): string => $ref['table'].'.'.$ref['column'])
                ->all());
        }

        $columns = [];

        foreach (array_unique(Schema::getTableListing(schemaQualified: false)) as $table) {
            try {
                foreach (Schema::getForeignKeys($table) as $foreignKey) {
                    if ($foreignKey['foreign_table'] !== MediaLibrary::table() || count($foreignKey['columns']) !== 1) {
                        continue;
                    }

                    $columns[] = ['table' => $table, 'column' => $foreignKey['columns'][0]];
                }
            } catch (Throwable) {
                // A view or a table the driver cannot introspect holds no keys.
            }
        }

        return $columns;
    }

    /** Tests and migrations change the schema mid-process. */
    public static function flush(): void
    {
        self::$columns = null;
    }

    /**
     * Ids kept in a key/value table (`media-library.usage.settings`): rows whose
     * key matches the pattern and whose value is this id. Read raw, because a
     * host may cast the value column as an array while these keys hold a scalar.
     */
    private static function settingsUsing(int $id): int
    {
        $config = config('media-library.usage.settings');

        if (! is_array($config) || ! isset($config['model'])) {
            return 0;
        }

        $keyColumn = (string) ($config['key_column'] ?? 'key');
        $valueColumn = (string) ($config['value_column'] ?? 'value');
        $pattern = (string) ($config['key_pattern'] ?? '/(^|_)(image|logo|favicon|og_image|icon)(_id)?$/');

        return $config['model']::query()
            ->get([$keyColumn, $valueColumn])
            ->filter(function (Model $row) use ($id, $keyColumn, $valueColumn, $pattern): bool {
                if (preg_match($pattern, (string) $row->getAttribute($keyColumn)) !== 1) {
                    return false;
                }

                $value = json_decode((string) $row->getRawOriginal($valueColumn), true);

                return is_scalar($value) && (string) $value === (string) $id;
            })
            ->count();
    }
}
