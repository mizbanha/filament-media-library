<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Mediable;
use Mizbanha\FilamentMediaLibrary\Support\AutoFolders;
use Mizbanha\FilamentMediaLibrary\Support\MediaCollection;
use Mizbanha\FilamentMediaLibrary\Support\Sources;

/**
 * Library files on any model, in named collections, without a table of your
 * own: one `mediables` table joins them, with an order and free properties.
 *
 *   class Product extends Model {
 *       use HasMediaLibrary;
 *
 *       public function registerMediaCollections(): void {
 *           $this->mediaCollection('cover')->single()->accepts('image/*');
 *           $this->mediaCollection('gallery')->accepts('image/*')->max(12);
 *           $this->mediaCollection('documents')->accepts('application/pdf');
 *       }
 *   }
 *
 *   $product->attachMedia([4, 9], 'gallery');
 *   $product->getFirstMediaUrl('cover', 'thumb');
 *   MediaPickerField::make('gallery')->collection('gallery')->multiple();
 *
 * A file attached anywhere counts as used, so the library will not delete it.
 */
trait HasMediaLibrary
{
    /** @var array<string, MediaCollection>|null */
    protected ?array $mediaCollections = null;

    public function registerMediaCollections(): void {}

    public function mediaCollection(string $name): MediaCollection
    {
        return $this->mediaCollections[$name] ??= new MediaCollection($name);
    }

    /** @return array<string, MediaCollection> */
    public function getMediaCollections(): array
    {
        if ($this->mediaCollections === null) {
            $this->mediaCollections = [];
            $this->registerMediaCollections();
        }

        return $this->mediaCollections;
    }

    public function getMediaCollection(string $name): MediaCollection
    {
        return $this->getMediaCollections()[$name] ?? new MediaCollection($name);
    }

    /** Every attached file of the default source, all collections. */
    public function libraryMedia(): MorphToMany
    {
        [$model, $table] = Sources::using(null, fn (): array => [MediaLibrary::model(), MediaLibrary::tableName('mediables')]);

        return $this->morphToMany($model, 'mediable', $table, 'mediable_id', 'media_id')
            ->using(Mediable::class)
            ->withPivot(['id', 'collection', 'order_column', 'custom_properties'])
            ->withTimestamps()
            ->orderBy($table.'.order_column');
    }

    /**
     * A collection's files in order — from every library source; a file of
     * another source is attached in that source's own `mediables` table.
     *
     * @return Collection<int, Model>
     */
    public function getMedia(string $collection = 'default'): Collection
    {
        $rows = $this->relationLoaded('libraryMedia')
            ? $this->getRelation('libraryMedia')
            : $this->libraryMedia()->get();

        $media = $rows->filter(fn (Model $m): bool => $m->getRelation('pivot')->getAttribute('collection') === $collection)->values();

        foreach (array_keys(Sources::configured()) as $source) {
            $media = $media->concat($this->mediaOfSource($source, $collection));
        }

        return $media->sortBy(fn (Model $m): int => (int) $m->getRelation('pivot')->getAttribute('order_column'))->values();
    }

    /** What a field stores for this collection: ids, or "source:id". @return list<int|string> */
    public function getMediaValues(string $collection = 'default'): array
    {
        return $this->getMedia($collection)->map(fn (Model $m): int|string => Sources::encode(Sources::of($m), (int) $m->getKey()))->all();
    }

    public function getFirstMedia(string $collection = 'default'): ?Model
    {
        return $this->getMedia($collection)->first();
    }

    public function getFirstMediaUrl(string $collection = 'default', ?string $conversion = null): ?string
    {
        $media = $this->getFirstMedia($collection);

        if ($media === null) {
            return $this->getMediaCollection($collection)->getFallbackUrl();
        }

        return $this->mediaUrl($media, $collection, $conversion);
    }

    /**
     * A conversion's URL: a library conversion, then a named crop of that image,
     * then the collection's own size rendered on the fly.
     */
    public function mediaUrl(Model $media, string $collection, ?string $conversion = null): ?string
    {
        if ($conversion === null) {
            return MediaLibrary::url($media);
        }

        $url = MediaLibrary::conversionUrl($media, $conversion, false);

        if ($url !== null) {
            return $url;
        }

        $size = $this->getMediaCollection($collection)->getConversions()[$conversion] ?? null;

        if ($size !== null && MediaLibrary::isImage($media)) {
            return MediaLibrary::renderUrl($media, array_filter([
                'w' => $size['width'] ?? null, 'h' => $size['height'] ?? null, 'fit' => $size['fit'] ?? 'crop', 'fm' => $size['format'] ?? null,
            ]));
        }

        return MediaLibrary::url($media);
    }

    /**
     * Add files to a collection (after what is there, skipping ones already in).
     *
     * @param  int|string|list<int|string>  $ids  ids, or "source:id"
     * @param  array<string, mixed>  $properties
     */
    public function attachMedia(int|string|array $ids, string $collection = 'default', array $properties = []): void
    {
        $values = $this->mediaValues((array) $ids);
        $definition = $this->getMediaCollection($collection);
        $current = $this->getMediaValues($collection);

        if ($definition->isSingle()) {
            $this->syncMedia(array_slice($values, -1), $collection);

            return;
        }

        $order = count($current);

        foreach ($values as $value) {
            if (in_array($value, $current, true)) {
                continue;
            }

            [$source, $id] = Sources::decode($value);
            Sources::using($source, fn () => $definition->assertAccepts((int) $id, count($current) + 1));
            $this->writeAttachment($source, (int) $id, $collection, $order++, $properties);
            $current[] = $value;
        }

        $this->unsetRelation('libraryMedia');
    }

    /**
     * Make a collection exactly these files, in this order.
     *
     * @param  list<int|string>  $ids  ids, or "source:id"
     */
    public function syncMedia(array $ids, string $collection = 'default'): void
    {
        $values = $this->mediaValues($ids);
        $definition = $this->getMediaCollection($collection);

        if ($definition->isSingle()) {
            $values = array_slice($values, 0, 1);
        }

        $bySource = [];

        foreach ($values as $order => $value) {
            [$source, $id] = Sources::decode($value);
            Sources::using($source, fn () => $definition->assertAccepts((int) $id, $order + 1));
            $bySource[$source ?? 'default'][$order] = (int) $id;
        }

        foreach (Sources::names() as $source) {
            $keep = $bySource[$source] ?? [];

            $this->onMediables($source, function ($db, string $table) use ($keep, $collection): void {
                $db->transaction(function () use ($db, $table, $keep, $collection): void {
                    $db->table($table)
                        ->where('mediable_type', $this->getMorphClass())
                        ->where('mediable_id', $this->getKey())
                        ->where('collection', $collection)
                        ->whereNotIn('media_id', $keep === [] ? [0] : array_values($keep))
                        ->delete();

                    foreach ($keep as $order => $id) {
                        $db->table($table)->updateOrInsert(
                            ['mediable_type' => $this->getMorphClass(), 'mediable_id' => $this->getKey(), 'collection' => $collection, 'media_id' => $id],
                            ['order_column' => $order, 'updated_at' => now(), 'created_at' => now()],
                        );
                    }
                });
            });
        }

        $this->unsetRelation('libraryMedia');
    }

    /** @param  int|string|list<int|string>|null  $ids  null: the whole collection */
    public function detachMedia(int|string|array|null $ids = null, string $collection = 'default'): void
    {
        $bySource = [];

        foreach ($ids === null ? [] : $this->mediaValues((array) $ids) as $value) {
            [$source, $id] = Sources::decode($value);
            $bySource[$source ?? 'default'][] = (int) $id;
        }

        foreach (Sources::names() as $source) {
            if ($ids !== null && ! isset($bySource[$source])) {
                continue;
            }

            $this->onMediables($source, function ($db, string $table) use ($ids, $bySource, $source, $collection): void {
                $query = $db->table($table)
                    ->where('mediable_type', $this->getMorphClass())
                    ->where('mediable_id', $this->getKey())
                    ->where('collection', $collection);

                if ($ids !== null) {
                    $query->whereIn('media_id', $bySource[$source]);
                }

                $query->delete();
            });
        }

        $this->unsetRelation('libraryMedia');
    }

    public static function bootHasMediaLibrary(): void
    {
        static::deleting(function (Model $model): void {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }

            // The files stay in the library; only the attachments go — in every source.
            foreach (Sources::names() as $source) {
                $model->onMediables($source, fn ($db, string $table) => $db->table($table)
                    ->where('mediable_type', $model->getMorphClass())
                    ->where('mediable_id', $model->getKey())
                    ->delete());
            }

            app(AutoFolders::class)->deleted($model);
        });

        // Its auto folder follows a rename.
        static::updated(function (Model $model): void {
            app(AutoFolders::class)->renamed($model);
        });
    }

    /** @return Collection<int, Model> one source's files of a collection, each with its pivot row */
    protected function mediaOfSource(string $source, string $collection): Collection
    {
        $rows = $this->onMediables($source, fn ($db, string $table) => $db->table($table)
            ->where('mediable_type', $this->getMorphClass())
            ->where('mediable_id', $this->getKey())
            ->where('collection', $collection)
            ->orderBy('order_column')
            ->get()) ?? collect();

        if ($rows->isEmpty()) {
            return new Collection;
        }

        $media = MediaLibrary::resolveMany($rows->map(fn (object $row): string => $source.':'.$row->media_id)->all());

        return new Collection($rows->map(function (object $row) use ($media, $source): ?Model {
            $model = $media[$source.':'.$row->media_id] ?? null;

            return $model?->setRelation('pivot', (new Mediable)->forceFill((array) $row));
        })->filter()->values()->all());
    }

    /** @param  array<string, mixed>  $properties */
    protected function writeAttachment(?string $source, int $id, string $collection, int $order, array $properties): void
    {
        $this->onMediables($source ?? 'default', fn ($db, string $table) => $db->table($table)->insert([
            'mediable_type' => $this->getMorphClass(), 'mediable_id' => $this->getKey(), 'media_id' => $id,
            'collection' => $collection, 'order_column' => $order,
            'custom_properties' => $properties === [] ? null : json_encode($properties),
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /**
     * Run against one source's `mediables` table; null when that source has none
     * (a custom model without the package's tables).
     *
     * @template T
     *
     * @param  \Closure(Connection, string): T  $callback
     * @return T|null
     */
    public function onMediables(string $source, \Closure $callback): mixed
    {
        return Sources::using($source, function () use ($callback): mixed {
            $table = MediaLibrary::tableName('mediables');

            return MediaLibrary::schema()->hasTable($table) ? $callback(MediaLibrary::db(), $table) : null;
        });
    }

    /**
     * @param  list<mixed>  $values
     * @return list<int|string> unique, as fields store them
     */
    private function mediaValues(array $values): array
    {
        $out = [];

        foreach ($values as $value) {
            [$source, $id] = Sources::decode($value);

            if ($id !== null && $id > 0) {
                $out[] = Sources::encode($source, $id);
            }
        }

        return array_values(array_unique($out));
    }
}
