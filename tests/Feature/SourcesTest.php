<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Jobs\GenerateConversions;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Mizbanha\FilamentMediaLibrary\Tests\TestPost;

/*
| A second library in the package's own tables under a prefix ("archive"),
| next to the default one.
*/
beforeEach(function () {
    config(['media-library.sources' => ['archive' => ['label' => 'Archive', 'driver' => 'native', 'table_prefix' => 'archive_']]]);
    $this->artisan('media-library:sources', ['--migrate' => true])->assertSuccessful();

    Schema::create('test_posts', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->timestamps();
    });
});

function archived(string $name = 'old.png'): Model
{
    return Sources::using('archive', fn () => storeMedia(pngUpload($name)));
}

it('keeps another library in its own tables and switches between them on the page', function () {
    $current = storeMedia(pngUpload('now.png'));
    $old = archived();

    expect(DB::table('media')->pluck('id')->all())->toBe([$current->id])
        ->and(DB::table('archive_media')->pluck('id')->all())->toBe([$old->id])
        ->and(Sources::current())->toBeNull()
        ->and(config('media-library.tables.media'))->toBe('media');

    $page = Livewire::test(MediaManager::class, ['inline' => true]);
    expect($page->instance()->items->pluck('original_filename')->all())->toBe(['now.png'])
        ->and($page->html())->toContain('Archive');

    $page->call('switchSource', 'archive');
    expect($page->get('source'))->toBe('archive')
        ->and($page->instance()->items->pluck('original_filename')->all())->toBe(['old.png']);

    // The page around the component is back on the default source.
    expect(Sources::current())->toBeNull();

    $page->call('switchSource', 'default');
    expect($page->instance()->items->pluck('original_filename')->all())->toBe(['now.png']);

    // A source the person may not open.
    // A source the person may not open (TestCase allows every ability but this one).
    config(['media-library.sources.archive.can' => 'media-library.bypass-folder-access']);
    $page->call('switchSource', 'archive')->assertForbidden();
});

it('picks from a source, stores "archive:id" and shows it anywhere', function () {
    $old = archived();
    $constraints = MediaPickerField::make('cover')->source('archive')->getConstraints();

    expect($constraints['source'])->toBe('archive');

    Livewire::test(MediaManager::class)
        ->call('openPicker', 'data.cover', false, ['archive:'.$old->id], $constraints)
        ->assertSet('selected', [$old->id])
        ->call('pick', $old->id)
        ->assertDispatched('cf-media-picked', fn ($name, $params) => $params['ids'] === ['archive:'.$old->id]);

    $resolved = MediaLibrary::resolve('archive:'.$old->id);
    expect($resolved->getTable())->toBe('archive_media')
        ->and(Sources::of($resolved))->toBe('archive')
        ->and(MediaLibrary::resolve($old->id))->toBeNull()          // not a file of the default source
        ->and(MediaLibrary::resolve('nowhere:1'))->toBeNull();

    $html = Blade::render('<x-media-library::image :media="$v" />', ['v' => 'archive:'.$old->id]);
    expect($html)->toContain('<img')->toContain(MediaLibrary::url($resolved));

    // Order kept, missing ones left out.
    expect(array_keys(MediaLibrary::resolveMany(['archive:'.$old->id, 999])))->toBe(['archive:'.$old->id]);
});

it('mixes sources in one collection, each attached in its own table', function () {
    $post = TestPost::query()->create(['title' => 'Mixed']);
    $current = storeMedia(pngUpload('a.png'));
    $old = archived('b.png');

    $post->syncMedia(['archive:'.$old->id, $current->id], 'gallery');

    expect($post->getMediaValues('gallery'))->toBe(['archive:'.$old->id, $current->id])
        ->and(DB::table('mediables')->count())->toBe(1)
        ->and(DB::table('archive_mediables')->count())->toBe(1)
        ->and(Sources::using('archive', fn () => MediaUsage::isUsed($old)))->toBeTrue();

    $post->detachMedia('archive:'.$old->id, 'gallery');
    expect($post->getMediaValues('gallery'))->toBe([$current->id]);

    $post->attachMedia(['archive:'.$old->id], 'gallery');
    $post->forceDelete();
    expect(DB::table('archive_mediables')->count())->toBe(0);
});

it('signs links with their source and queues conversions in it', function () {
    $old = archived();
    Sources::using('archive', function () use ($old): void {
        Storage::disk('local')->put('secret/x.png', Storage::disk('public')->get(MediaLibrary::path($old)));
        $old->forceFill(['disk' => 'local', 'directory' => 'secret', 'filename' => 'x.png', 'visibility' => 'private'])->save();
    });

    $url = MediaLibrary::url(MediaLibrary::resolve('archive:'.$old->id));
    expect($url)->toContain('source=archive');
    $this->get($url)->assertOk();

    Bus::fake([GenerateConversions::class]);
    config(['media-library.conversions_queue' => 'default']);
    archived('queued.png');
    Bus::assertDispatched(GenerateConversions::class, fn (GenerateConversions $job) => $job->source === 'archive');
});
