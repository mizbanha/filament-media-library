<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
| driver = disk: the files already on a disk, browsed and changed in place.
*/
beforeEach(function () {
    Storage::fake('assets');
    File::delete(glob(storage_path('media-library/*.sqlite')) ?: []);

    $png = (string) file_get_contents(pngUpload('x.png', 300, 200)->getRealPath());
    Storage::disk('assets')->put('readme.txt', 'hello');
    Storage::disk('assets')->put('photos/cat.png', $png);
    Storage::disk('assets')->put('photos/2025/dog.png', $png.' ');

    useDiskSource();
});

afterEach(function () {
    Sources::reset();
    File::delete(glob(storage_path('media-library/*.sqlite')) ?: []);
});

function useDiskSource(string $metadata = 'none'): void
{
    config(['media-library.sources' => ['assets' => ['label' => 'Assets', 'driver' => 'disk', 'disk' => 'assets', 'metadata' => $metadata, 'sync_ttl' => 0]]]);
}

function folderNamed(string $name): MediaFolder
{
    return Sources::using('assets', fn () => MediaFolder::query()->where('name', $name)->firstOrFail());
}

it('shows what is on the disk, folders as directories, nothing in the project database', function () {
    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets']);

    expect($page->instance()->items->pluck('filename')->all())->toBe(['readme.txt'])
        ->and($page->instance()->folders->pluck('name')->all())->toBe(['photos']);

    $page->call('openFolder', folderNamed('photos')->id);
    expect($page->instance()->items->pluck('filename')->all())->toBe(['cat.png'])
        ->and($page->instance()->folders->pluck('name')->all())->toBe(['2025']);

    $cat = $page->instance()->items->first();
    expect(MediaLibrary::thumbnailUrl($cat))->toContain('/render/')->toContain('source=assets')
        ->and(DB::table('media')->count())->toBe(0)
        ->and(Schema::hasTable('assets_media'))->toBeFalse()
        ->and(file_exists(storage_path('media-library/assets.sqlite')))->toBeTrue();

    $this->get(MediaLibrary::thumbnailUrl($cat))->assertOk();
    expect(Storage::disk('assets')->allFiles('.media-library'))->not->toBeEmpty();

    // The thumbnails directory is the library's own: never listed.
    $page->call('openFolder', null);
    expect($page->instance()->folders->pluck('name')->all())->toBe(['photos']);
});

it('uploads, renames, moves and deletes the files themselves', function () {
    $disk = Storage::disk('assets');
    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets']);
    $photos = folderNamed('photos');

    $new = Sources::using('assets', fn () => MediaLibrary::store(pngUpload('New Photo.png'), [], auth()->id(), $photos->id));
    expect($disk->exists('photos/new-photo.png'))->toBeTrue()
        ->and($new->directory)->toBe('photos');

    $page->call('openFolder', $photos->id)->call('showDetails', $new->id)
        ->set('edit.original_filename', 'Sunset.png')->call('saveDetails');
    expect($disk->exists('photos/sunset.png'))->toBeTrue()->and($disk->exists('photos/new-photo.png'))->toBeFalse();

    $page->call('moveTo', null, [$new->id]);
    expect($disk->exists('sunset.png'))->toBeTrue()->and($disk->exists('photos/sunset.png'))->toBeFalse();

    $page->call('openFolder', null)->call('createFolder', 'Docs');
    expect($disk->directories())->toContain('Docs');

    $page->call('renameFolder', $photos->id, 'Pictures');
    expect($disk->exists('Pictures/cat.png'))->toBeTrue()
        ->and($disk->exists('Pictures/2025/dog.png'))->toBeTrue()
        ->and($disk->exists('photos/cat.png'))->toBeFalse()
        ->and(Sources::using('assets', fn () => MediaLibrary::query()->where('filename', 'cat.png')->value('directory')))->toBe('Pictures');

    $page->call('moveFolder', folderNamed('Docs')->id, folderNamed('Pictures')->id);
    expect($disk->directories('Pictures'))->toContain('Pictures/Docs');

    $page->call('deleteFolder', folderNamed('Docs')->id);
    expect($disk->directories('Pictures'))->not->toContain('Pictures/Docs');

    Sources::using('assets', fn () => MediaLibrary::queryWithTrashed()->find($new->id)->forceDelete());
    expect($disk->exists('sunset.png'))->toBeFalse();
});

it('never leaves its root: no dot folders, no renaming a file to an executable', function () {
    $disk = Storage::disk('assets');
    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets']);

    foreach (['..', '.', '.hidden'] as $name) {
        $page->call('createFolder', $name);
    }
    expect(Sources::using('assets', fn () => MediaFolder::query()->whereIn('name', ['..', '.', '.hidden'])->count()))->toBe(0);

    // A ".." folder made some other way never resolves to a path on the disk.
    expect(fn () => Sources::using('assets', fn () => MediaFolder::query()->forceCreate(['name' => '..'])))
        ->toThrow(HttpException::class);
    expect($disk->directories())->not->toContain('..');

    $file = Sources::using('assets', fn () => MediaLibrary::store(pngUpload('pic.png'), [], auth()->id(), null));
    $page->call('showDetails', $file->id)->set('edit.original_filename', 'shell.php')->call('saveDetails');
    expect($disk->exists('shell.png'))->toBeTrue()->and($disk->exists('shell.php'))->toBeFalse();
});

it('notices files added and removed outside the library', function () {
    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets']);
    expect($page->instance()->items->pluck('filename')->all())->toBe(['readme.txt']);

    Storage::disk('assets')->put('notes.txt', 'new');
    Storage::disk('assets')->delete('readme.txt');
    Storage::disk('assets')->deleteDirectory('photos');

    $page->call('$refresh');
    expect($page->instance()->items->pluck('filename')->all())->toBe(['notes.txt'])
        ->and($page->instance()->folders)->toHaveCount(0)
        ->and(Sources::using('assets', fn () => MediaLibrary::queryWithTrashed()->count()))->toBe(1);

    $this->artisan('media-library:sync', ['source' => 'assets'])->assertSuccessful();
    $this->artisan('media-library:sync', ['source' => 'default'])->assertFailed();
});

it('keeps a file’s details in a sidecar that outlives the index', function () {
    useDiskSource('sidecar');
    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets'])
        ->call('openFolder', folderNamed('photos')->id);
    $cat = $page->instance()->items->first();

    $page->call('showDetails', $cat->id)
        ->set('edit.alt_text.en', 'A grey cat')
        ->set('edit.tags', ['Pets'])
        ->call('saveDetails');

    $sidecar = json_decode(Storage::disk('assets')->get('photos/.cat.png.json'), true);
    expect($sidecar['alt_text'])->toBe(['en' => 'A grey cat'])->and($sidecar['tags'])->toBe(['Pets']);

    // A new server: an empty index, rebuilt from the disk.
    Sources::reset();
    File::delete(storage_path('media-library/assets.sqlite'));
    $this->artisan('media-library:sync', ['source' => 'assets'])->assertSuccessful();

    $again = Sources::using('assets', fn () => MediaLibrary::query()->where('filename', 'cat.png')->firstOrFail());
    expect($again->getTranslation('alt_text', 'en'))->toBe('A grey cat')
        ->and(Sources::using('assets', fn () => MediaLibrary::tags()->namesOf($again)))->toBe(['Pets']);
});

it('can keep its index in the project database instead', function () {
    useDiskSource('indexed');
    $this->artisan('media-library:sources', ['--migrate' => true])->assertSuccessful();

    $page = Livewire::test(MediaManager::class, ['inline' => true, 'source' => 'assets']);

    expect($page->instance()->items->pluck('filename')->all())->toBe(['readme.txt'])
        ->and(Schema::hasTable('assets_media'))->toBeTrue()
        ->and(DB::table('assets_media')->count())->toBe(1)
        ->and(file_exists(storage_path('media-library/assets.sqlite')))->toBeFalse();
});
