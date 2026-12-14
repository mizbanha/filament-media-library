<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaTag;
use Spatie\Tags\Tag;

/**
 * php artisan media-library:tags-migrate --to=spatie|native — copies every tag
 * (all translations, per tenant) and every tagging from one driver to the other.
 * Safe to run twice; the source is left as it is. Switch `tags.driver` afterwards.
 */
final class TagsMigrateCommand extends Command
{
    protected $signature = 'media-library:tags-migrate {--to= : spatie or native}';

    protected $description = 'Copy media tags between the native tables and spatie/laravel-tags';

    public function handle(): int
    {
        $to = (string) $this->option('to');

        if (! in_array($to, ['spatie', 'native'], true)) {
            $this->error('Use --to=spatie or --to=native.');

            return self::FAILURE;
        }

        if (! class_exists(Tag::class) || ! Schema::hasTable((new Tag)->getTable())) {
            $this->error('spatie/laravel-tags is not installed and migrated.');

            return self::FAILURE;
        }

        if (! MediaLibrary::schema()->hasTable(MediaLibrary::tableName('taggables'))) {
            $this->error('The native tag tables are missing: run the media library migrations.');

            return self::FAILURE;
        }

        [$tags, $links] = DB::transaction(fn (): array => $to === 'spatie' ? $this->toSpatie() : $this->toNative());

        $this->info("{$tags} tag(s), {$links} tagging(s) copied. Now set media-library.tags.driver to '{$to}'.");

        return self::SUCCESS;
    }

    /** @return array{int, int} */
    private function toSpatie(): array
    {
        $type = (string) config('media-library.tags.type', 'media');
        $morph = (string) config('tags.taggable.morph_name', 'taggable');
        $pivot = (string) config('tags.taggable.table_name', 'taggables');
        $mediaType = (new (MediaLibrary::model()))->getMorphClass();
        $links = 0;
        $map = [];

        foreach (MediaTag::query()->withoutGlobalScopes()->get() as $tag) {
            $tagType = $tag->getAttribute('tenant_id') !== null ? $type.':'.$tag->getAttribute('tenant_id') : $type;
            $names = array_filter($tag->getTranslations('name'));
            $target = Tag::query()->where('type', $tagType)->get()
                ->first(fn (Tag $t): bool => array_intersect(array_map('mb_strtolower', $t->getTranslations('name')), array_map('mb_strtolower', $names)) !== []);

            $map[$tag->getKey()] = ($target ?? Tag::query()->create(['name' => $names, 'type' => $tagType]))->getKey();
        }

        foreach (MediaLibrary::db()->table(MediaLibrary::tableName('taggables'))->get() as $row) {
            if (isset($map[$row->tag_id])) {
                $links += DB::table($pivot)->insertOrIgnore(['tag_id' => $map[$row->tag_id], $morph.'_type' => $mediaType, $morph.'_id' => $row->media_id]);
            }
        }

        return [count($map), $links];
    }

    /** @return array{int, int} */
    private function toNative(): array
    {
        $type = (string) config('media-library.tags.type', 'media');
        $morph = (string) config('tags.taggable.morph_name', 'taggable');
        $pivot = (string) config('tags.taggable.table_name', 'taggables');
        $mediaType = (new (MediaLibrary::model()))->getMorphClass();
        $tenancy = MediaLibrary::hasColumn('tenant_id') && MediaLibrary::schema()->hasColumn(MediaLibrary::tableName('tags'), 'tenant_id');
        $links = 0;
        $map = [];

        $source = Tag::query()->where(fn ($q) => $q->where('type', $type)->orWhere('type', 'like', $type.':%'))->get();

        foreach ($source as $tag) {
            $names = array_filter($tag->getTranslations('name'));
            $first = trim((string) reset($names));
            $slug = Str::slug($first) ?: mb_strtolower($first);
            $tenant = str_contains((string) $tag->type, ':') ? substr((string) $tag->type, strlen($type) + 1) : null;

            $query = MediaTag::query()->withoutGlobalScopes()->where('slug', $slug);
            $tenancy && $query->where('tenant_id', $tenant);

            $map[$tag->getKey()] = ($query->first() ?? MediaTag::query()->withoutGlobalScopes()->create(
                ['name' => $names, 'slug' => $slug] + ($tenancy ? ['tenant_id' => $tenant] : []),
            ))->getKey();
        }

        foreach (DB::table($pivot)->where($morph.'_type', $mediaType)->whereIn('tag_id', array_keys($map))->get() as $row) {
            $links += MediaLibrary::db()->table(MediaLibrary::tableName('taggables'))->insertOrIgnore(['tag_id' => $map[$row->tag_id], 'media_id' => $row->{$morph.'_id'}]);
        }

        return [count($map), $links];
    }
}
