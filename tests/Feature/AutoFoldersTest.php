<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\AutoFolders;
use Mizbanha\FilamentMediaLibrary\Tests\TestPost;

beforeEach(function () {
    Schema::create('test_posts', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->timestamps();
    });
});

function folderPath(int $id): string
{
    $names = [];

    for ($folder = MediaFolder::query()->find($id); $folder; $folder = $folder->parent) {
        array_unshift($names, $folder->name);
    }

    return implode('/', $names);
}

it('makes model, record and collection folders once, keyed to what they belong to', function () {
    $post = TestPost::query()->create(['title' => 'Hello/World']);
    $auto = app(AutoFolders::class);

    $id = $auto->folderFor(TestPost::class, $post, 'gallery', 'collection');

    expect(folderPath($id))->toBe('Test Posts/Hello World #'.$post->id.'/Gallery')
        ->and($auto->folderFor(TestPost::class, $post, 'gallery', 'collection'))->toBe($id)
        ->and(MediaFolder::query()->count())->toBe(3)
        ->and(MediaFolder::query()->find($id)->auto_key)->toBe(TestPost::class.':'.$post->id.':gallery')
        ->and(folderPath($auto->folderFor(TestPost::class, null, null, 'record')))->toBe('Test Posts');
});

it('opens the picker in the field’s folder, made only then, and refuses a forged token', function () {
    config(['media-library.auto_folders.mode' => 'record']);
    $post = TestPost::query()->create(['title' => 'Trip']);

    $constraints = MediaPickerField::make('cover')->model($post)->getConstraints();
    expect($constraints['auto'])->toBeString()->and(MediaFolder::query()->count())->toBe(0);

    $component = Livewire::test(MediaManager::class)->call('openPicker', 'data.cover', false, [], $constraints);
    expect(folderPath($component->get('folderId')))->toBe('Test Posts/Trip #'.$post->id);

    $forged = $constraints;
    $forged['auto'] = encrypt(['class' => 'Illuminate\\Support\\Collection', 'key' => 1, 'collection' => null, 'mode' => 'record']).'x';
    Livewire::test(MediaManager::class)->call('openPicker', 'data.cover', false, [], $forged)->assertSet('folderId', null);

    // Off for one field, or with an explicit folder: no token.
    expect(MediaPickerField::make('cover')->model($post)->autoFolder(false)->getConstraints()['auto'])->toBeNull()
        ->and(MediaPickerField::make('cover')->model($post)->folder('Covers')->getConstraints()['auto'])->toBeNull();
});

it('moves files uploaded before the record existed into its folder', function () {
    $auto = app(AutoFolders::class);
    $pending = $auto->folderFor(TestPost::class, null, null, 'record');
    $early = storeMedia(pngUpload('early.png'), $pending);
    $elsewhere = storeMedia(pngUpload('other.png'));

    $post = TestPost::query()->create(['title' => 'New']);
    $auto->adopt($post, [$early->id, $elsewhere->id], 'cover', 'record');

    expect(folderPath($early->refresh()->folder_id))->toBe('Test Posts/New #'.$post->id)
        ->and($elsewhere->refresh()->folder_id)->toBeNull();
});

it('follows a rename, and cleans up after a deleted record as configured', function () {
    $post = TestPost::query()->create(['title' => 'Old']);
    $folder = app(AutoFolders::class)->folderFor(TestPost::class, $post, 'gallery', 'collection');
    $media = storeMedia(pngUpload('in.png'), $folder);

    $post->update(['title' => 'Renamed']);
    expect(folderPath($folder))->toBe('Test Posts/Renamed #'.$post->id.'/Gallery');

    config(['media-library.auto_folders.on_delete' => 'trash']);
    $post->delete();

    expect(MediaFolder::query()->whereNotNull('auto_key')->pluck('auto_key')->all())->toBe([TestPost::class])
        ->and($media->refresh()->trashed())->toBeTrue();
});

it('prunes auto folders left empty, never a person’s folders', function () {
    $post = TestPost::query()->create(['title' => 'Empty']);
    app(AutoFolders::class)->folderFor(TestPost::class, $post, null, 'record');
    $kept = app(AutoFolders::class)->folderFor(TestPost::class, TestPost::query()->create(['title' => 'Full']), null, 'record');
    storeMedia(pngUpload('x.png'), $kept);
    MediaFolder::query()->create(['name' => 'Mine']);

    $this->travel(2)->days();
    $this->artisan('media-library:prune')->assertSuccessful();

    expect(MediaFolder::query()->orderBy('id')->pluck('name')->all())->toBe(['Test Posts', 'Full #2', 'Mine']);
});
