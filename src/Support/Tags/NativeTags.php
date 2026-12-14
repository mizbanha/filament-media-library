<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Tags;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaTag;

/** The library's own `media_tags` / `media_taggables` (translatable, per tenant). */
final class NativeTags implements TagDriver
{
    public function available(): bool
    {
        return MediaLibrary::schema()->hasTable(MediaLibrary::tableName('taggables'));
    }

    public function all(): array
    {
        return MediaTag::query()->get()
            ->map(fn (MediaTag $tag): array => ['id' => (int) $tag->id, 'label' => $tag->label(), 'color' => $tag->color])
            ->sortBy('label')->values()->all();
    }

    public function namesOf(Model $media): array
    {
        $ids = $this->pivot()->where('media_id', $media->getKey())->pluck('tag_id')->all();

        return MediaTag::query()->whereKey($ids)->get()->map(fn (MediaTag $t): string => $t->label())->values()->all();
    }

    public function sync(Model $media, array $names): void
    {
        $ids = collect($names)->map(fn ($n): string => trim((string) $n))->filter()->unique()
            ->map(fn (string $name): int => (int) MediaTag::findOrCreateNamed($name)->getKey())
            ->unique()->all();

        $this->pivot()->where('media_id', $media->getKey())->delete();

        foreach ($ids as $tagId) {
            $this->pivot()->insert(['tag_id' => $tagId, 'media_id' => $media->getKey()]);
        }
    }

    public function attach(Model $media, string $name): void
    {
        $this->pivot()->insertOrIgnore(['tag_id' => MediaTag::findOrCreateNamed($name)->getKey(), 'media_id' => $media->getKey()]);
    }

    public function detach(Model $media, string $name): void
    {
        if (($tag = MediaTag::query()->where('slug', self::slug($name))->first()) !== null) {
            $this->pivot()->where('media_id', $media->getKey())->where('tag_id', $tag->getKey())->delete();
        }
    }

    public function idsForNames(array $names): array
    {
        return MediaTag::query()->whereIn('slug', array_map(self::slug(...), $names))->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function idsMatching(string $term): array
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return MediaTag::query()->where('name', 'like', $like)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function mediaIds(array $tagIds): Builder
    {
        return $this->pivot()->whereIn('tag_id', $tagIds)->select('media_id');
    }

    private function pivot(): Builder
    {
        return MediaLibrary::db()->table(MediaLibrary::tableName('taggables'));
    }

    private static function slug(string $name): string
    {
        return Str::slug(trim($name)) ?: mb_strtolower(trim($name));
    }
}
