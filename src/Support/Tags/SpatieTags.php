<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Tags;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Spatie\Tags\Tag;

/**
 * spatie/laravel-tags: the project's own `tags` / `taggables`, so media share
 * tags with everything else that uses them. Library tags are kept apart by a
 * type (`tags.type`, plus `:{tenant}` when the library is multi-tenant).
 */
final class SpatieTags implements TagDriver
{
    public function available(): bool
    {
        return class_exists(Tag::class) && Schema::hasTable($this->tagTable()) && Schema::hasTable($this->pivotTable());
    }

    public function all(): array
    {
        return $this->tags()
            ->map(fn (Tag $tag): array => ['id' => (int) $tag->getKey(), 'label' => $this->label($tag), 'color' => null])
            ->sortBy('label')->values()->all();
    }

    public function namesOf(Model $media): array
    {
        $ids = $this->pivotOf($media)->pluck('tag_id')->all();

        return $this->tagModel()::query()->whereKey($ids)->get()->map(fn (Tag $t): string => $this->label($t))->values()->all();
    }

    public function sync(Model $media, array $names): void
    {
        $ids = collect($names)->map(fn ($n): string => trim((string) $n))->filter()->unique()
            ->map(fn (string $name): int => (int) $this->findOrCreate($name)->getKey())
            ->unique()->all();

        // Only this library's tags: the record's other tag types stay.
        $this->pivotOf($media)->whereIn('tag_id', $this->tags()->modelKeys())->delete();

        foreach ($ids as $tagId) {
            $this->pivot()->insertOrIgnore($this->row($media, $tagId));
        }
    }

    public function attach(Model $media, string $name): void
    {
        $this->pivot()->insertOrIgnore($this->row($media, (int) $this->findOrCreate($name)->getKey()));
    }

    public function detach(Model $media, string $name): void
    {
        if (($tag = $this->find($name)) !== null) {
            $this->pivotOf($media)->where('tag_id', $tag->getKey())->delete();
        }
    }

    public function idsForNames(array $names): array
    {
        return array_values(array_filter(array_map(fn ($n): ?int => ($t = $this->find((string) $n)) ? (int) $t->getKey() : null, $names)));
    }

    public function idsMatching(string $term): array
    {
        // Spatie stores names as escaped JSON, so a SQL LIKE misses non-Latin text; tags are few.
        $term = mb_strtolower(trim($term));

        return $this->tags()
            ->filter(fn (Tag $tag): bool => collect($tag->getTranslations('name'))->contains(fn ($v): bool => str_contains(mb_strtolower((string) $v), $term)))
            ->map(fn (Tag $tag): int => (int) $tag->getKey())->values()->all();
    }

    public function mediaIds(array $tagIds): Builder|array
    {
        $query = $this->pivot()
            ->where($this->morph().'_type', (new (MediaLibrary::model()))->getMorphClass())
            ->whereIn('tag_id', $tagIds)
            ->select($this->morph().'_id');

        // A subquery cannot reach across databases.
        return MediaLibrary::connection() === null ? $query : $query->pluck($this->morph().'_id')->all();
    }

    public function type(): string
    {
        $type = (string) config('media-library.tags.type', 'media');

        return MediaLibrary::tenancyEnabled() && ($tenant = MediaLibrary::tenantId()) !== null ? $type.':'.$tenant : $type;
    }

    /** @return Collection<int, Tag> */
    private function tags(): Collection
    {
        return $this->tagModel()::query()->where('type', $this->type())->get();
    }

    private function find(string $name): ?Tag
    {
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));

        return $this->tags()->first(fn (Tag $tag): bool => collect($tag->getTranslations('name'))
            ->contains(fn ($v): bool => mb_strtolower(trim((string) $v)) === $name));
    }

    /** The tag with this name in any language, created in the current one when new. */
    private function findOrCreate(string $name): Tag
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return $this->find($name) ?? $this->tagModel()::query()->create(['name' => [app()->getLocale() => $name], 'type' => $this->type()]);
    }

    private function label(Tag $tag): string
    {
        $names = $tag->getTranslations('name');

        return (string) ($names[app()->getLocale()] ?? $names[config('app.fallback_locale')] ?? reset($names) ?: '');
    }

    /** @return array<string, mixed> */
    private function row(Model $media, int $tagId): array
    {
        return ['tag_id' => $tagId, $this->morph().'_type' => $media->getMorphClass(), $this->morph().'_id' => $media->getKey()];
    }

    private function pivotOf(Model $media): Builder
    {
        return $this->pivot()->where($this->morph().'_type', $media->getMorphClass())->where($this->morph().'_id', $media->getKey());
    }

    private function pivot(): Builder
    {
        return DB::table($this->pivotTable());
    }

    /** @return class-string<Tag> */
    private function tagModel(): string
    {
        return config('tags.tag_model', Tag::class);
    }

    private function tagTable(): string
    {
        return (new ($this->tagModel()))->getTable();
    }

    private function pivotTable(): string
    {
        return (string) config('tags.taggable.table_name', 'taggables');
    }

    private function morph(): string
    {
        return (string) config('tags.taggable.morph_name', 'taggable');
    }
}
