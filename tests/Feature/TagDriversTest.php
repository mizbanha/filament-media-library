<?php

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaTag;
use Spatie\Tags\Tag;

/*
| tags.driver = spatie: the same library UI on spatie/laravel-tags' tables.
*/
beforeEach(function () {
    if (! class_exists(Tag::class)) {
        $this->markTestSkipped('spatie/laravel-tags is not installed.');
    }

    (require __DIR__.'/../../vendor/spatie/laravel-tags/database/migrations/create_tag_tables.php.stub')->up();
});

function useSpatieTags(): void
{
    config(['media-library.tags.driver' => 'spatie']);
}

it('tags, filters, searches and bulk-tags through spatie/laravel-tags', function () {
    useSpatieTags();
    $cat = storeMedia(pngUpload('cat.png'));
    $dog = storeMedia(pngUpload('dog.png'));

    $component = Livewire::test(MediaManager::class, ['inline' => true])
        ->call('showDetails', $cat->id)
        ->set('edit.tags', ['حیوان', 'Cute'])
        ->call('saveDetails');

    expect(DB::table('taggables')->where('taggable_id', $cat->id)->count())->toBe(2)
        ->and(DB::table('media_taggables')->count())->toBe(0)
        ->and(Tag::query()->pluck('type')->unique()->all())->toBe(['media']);

    $cute = Tag::findFromString('Cute', 'media');
    $component->set('filters.tags', [$cute->id]);
    expect($component->instance()->items->pluck('id')->all())->toBe([$cat->id]);

    // Persian names are stored as escaped JSON; search must still find them.
    $component->set('filters.tags', [])->set('search', 'حیو');
    expect($component->instance()->items->pluck('id')->all())->toBe([$cat->id]);

    $component->set('search', '')->set('selected', [$cat->id, $dog->id])->call('bulkTag', 'Pets');
    expect(MediaLibrary::tags()->namesOf($dog))->toBe(['Pets']);

    $component->set('selected', [$dog->id])->call('bulkTag', 'Pets', true);
    expect(MediaLibrary::tags()->namesOf($dog))->toBe([]);

    expect(MediaPickerField::make('photo')->tags(['cute'])->getConstraints()['tags'])->toBe([$cute->id]);
});

it('keeps the record’s other spatie tag types and cleans up on permanent delete', function () {
    useSpatieTags();
    $media = storeMedia();
    $other = Tag::findOrCreate('Featured', 'blog');
    DB::table('taggables')->insert(['tag_id' => $other->id, 'taggable_type' => $media->getMorphClass(), 'taggable_id' => $media->id]);

    MediaLibrary::tags()->sync($media, ['One']);
    MediaLibrary::tags()->sync($media, ['Two']);

    expect(DB::table('taggables')->where('taggable_id', $media->id)->pluck('tag_id')->sort()->values()->all())
        ->toBe(collect([$other->id, Tag::findFromString('Two', 'media')->id])->sort()->values()->all());

    $media->forceDelete();
    expect(DB::table('taggables')->where('taggable_id', $media->id)->where('tag_id', '!=', $other->id)->count())->toBe(0);
});

it('copies tags between the drivers', function () {
    $a = storeMedia(pngUpload('a.png'));
    $b = storeMedia(pngUpload('b.png'));
    MediaLibrary::tags()->sync($a, ['Sky', 'Sea']);
    MediaLibrary::tags()->sync($b, ['Sea']);
    MediaTag::query()->where('slug', 'sea')->first()->setTranslation('name', 'fa', 'دریا')->save();

    $this->artisan('media-library:tags-migrate', ['--to' => 'spatie'])->assertSuccessful();
    $this->artisan('media-library:tags-migrate', ['--to' => 'spatie'])->assertSuccessful(); // twice: no duplicates

    useSpatieTags();
    expect(Tag::query()->count())->toBe(2)
        ->and(Tag::findFromString('Sea', 'media')->getTranslation('name', 'fa'))->toBe('دریا')
        ->and(MediaLibrary::tags()->namesOf($a))->toEqualCanonicalizing(['Sky', 'Sea'])
        ->and(MediaLibrary::tags()->namesOf($b))->toBe(['Sea']);

    DB::table('media_taggables')->delete();
    MediaTag::query()->delete();
    $this->artisan('media-library:tags-migrate', ['--to' => 'native'])->assertSuccessful();

    config(['media-library.tags.driver' => 'native']);
    expect(MediaLibrary::tags()->namesOf($a))->toEqualCanonicalizing(['Sky', 'Sea'])
        ->and(MediaTag::query()->where('slug', 'sea')->first()->getTranslation('name', 'fa'))->toBe('دریا');
});
