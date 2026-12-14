<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support\Tags;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * Where tags live: the library's own tables (`native`) or spatie/laravel-tags
 * (`spatie`), chosen by `media-library.tags.driver`. Everything that reads or
 * writes tags goes through this, so both behave the same in the UI.
 */
interface TagDriver
{
    /** Installed and migrated. */
    public function available(): bool;

    /** @return list<array{id: int, label: string, color: string|null}> */
    public function all(): array;

    /** @return list<string> labels in the current language */
    public function namesOf(Model $media): array;

    /** @param  list<string>  $names  replaces the media's tags */
    public function sync(Model $media, array $names): void;

    public function attach(Model $media, string $name): void;

    public function detach(Model $media, string $name): void;

    /**
     * Existing tags with these names (any language).
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    public function idsForNames(array $names): array;

    /** @return list<int> tags whose name contains the term */
    public function idsMatching(string $term): array;

    /**
     * Media keys carrying any of these tags, for whereIn('id', …): a subquery, or
     * the keys themselves when the tags live on another database.
     *
     * @param  list<int>  $tagIds
     * @return Builder|list<int|string>
     */
    public function mediaIds(array $tagIds): Builder|array;
}
