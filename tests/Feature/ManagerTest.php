<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;
use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Models\MediaTag;
use Mizbanha\FilamentMediaLibrary\Models\MediaVersion;
use Mizbanha\FilamentMediaLibrary\Support\ChunkedUploads;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\MediaAction;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Mizbanha\FilamentMediaLibrary\Tests\TestUser;

it('renders the library page with files, folders, filters and details', function () {
    $folder = MediaFolder::query()->create(['name' => 'Animals']);
    $media = storeMedia();

    Livewire::test(MediaManager::class, ['inline' => true])
        ->assertSee('Animals')
        ->call('showDetails', $media->id)
        ->assertSet('detailId', $media->id)
        ->call('setView', 'list')
        ->assertSee(MediaLibrary::label($media))
        ->assertOk();
});

it('uploads in chunks and resumes from what the server already has', function () {
    $file = pngUpload('big.png', 800, 600);
    $bytes = file_get_contents($file->getRealPath());
    $chunks = app(ChunkedUploads::class);
    $session = $chunks->start($this->user->id, 'big.png', strlen($bytes), 'fp-1');

    $half = intdiv(strlen($bytes), 2);
    $chunks->append($session['id'], $this->user->id, 0, substr($bytes, 0, $half));

    // A reload: the same file asks again and learns where to continue.
    $again = $chunks->start($this->user->id, 'big.png', strlen($bytes), 'fp-1');
    expect($again['received'])->toBe($half);

    // A retried chunk at the wrong offset is ignored.
    expect($chunks->append($session['id'], $this->user->id, 0, 'xx'))->toBe($half);
    $chunks->append($session['id'], $this->user->id, $half, substr($bytes, $half));

    $result = Livewire::test(MediaManager::class, ['inline' => true])->call('storeChunked', $session['id'], [])->get('selected');
    expect(Media::query()->count())->toBe(1)->and(Media::query()->first()->original_filename)->toBe('big.png');
});

it('serves the chunk endpoints to signed-in users only', function () {
    $this->postJson(route('media-library.uploads.start'), ['name' => 'a.png', 'size' => 10, 'fingerprint' => 'x'])->assertOk()->assertJsonStructure(['id', 'received']);

    auth()->logout();
    $this->postJson(route('media-library.uploads.start'), ['name' => 'a.png', 'size' => 10, 'fingerprint' => 'x'])->assertUnauthorized();
});

it('holds a duplicate upload until the person decides', function () {
    $file = pngUpload('a.png', 50, 50, [9, 9, 9]);
    $bytes = file_get_contents($file->getRealPath());
    $first = storeMedia($file);

    $chunks = app(ChunkedUploads::class);
    $session = $chunks->start($this->user->id, 'again.png', strlen($bytes), 'fp-dup');
    $chunks->append($session['id'], $this->user->id, 0, $bytes);

    $component = Livewire::test(MediaManager::class, ['inline' => true]);
    $answer = $component->instance()->storeChunked($session['id']);

    expect($answer['ok'])->toBeFalse()->and($answer['duplicate'])->toBe($first->id)->and($answer['held'])->toBeString();

    $kept = $component->instance()->storeHeld($answer['held'], [], true);
    expect($kept['ok'])->toBeTrue()->and(Media::query()->count())->toBe(2);
});

it('moves deleted files to the trash, restores them and deletes them for good', function () {
    $media = storeMedia();
    $path = MediaLibrary::path($media);

    $component = Livewire::test(MediaManager::class, ['inline' => true])->call('deleteMedia', $media->id);
    expect(Media::query()->count())->toBe(0)->and(Media::onlyTrashed()->count())->toBe(1);
    Storage::disk('public')->assertExists($path);

    $component->call('restoreMedia', [$media->id]);
    expect(Media::query()->count())->toBe(1);

    $component->call('deleteMedia', $media->id)->call('forceDeleteMedia', [$media->id]);
    expect(Media::withTrashed()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('never deletes a file that is still used, attached or referenced', function () {
    Schema::create('banners', function (Blueprint $t) {
        $t->id();
        $t->foreignId('image_id')->constrained('media')->cascadeOnDelete();
    });
    DB::table('migrations')->insert(['migration' => 'banners', 'batch' => 9]);
    MediaUsage::flush();

    $media = storeMedia();
    DB::table('banners')->insert(['image_id' => $media->id]);

    Livewire::test(MediaManager::class, ['inline' => true])
        ->call('deleteMedia', $media->id)
        ->assertDispatched('cf-media-toast', type: 'error');

    expect(Media::query()->count())->toBe(1)->and(DB::table('banners')->count())->toBe(1);
});

it('keeps the old file as a version when an image is replaced, and restores it', function () {
    $media = storeMedia(pngUpload('v1.png', 300, 200));
    $oldPath = MediaLibrary::path($media);

    $replacement = pngUpload('v2.png', 500, 400);
    $bytes = file_get_contents($replacement->getRealPath());
    $chunks = app(ChunkedUploads::class);
    $session = $chunks->start($this->user->id, 'v2.png', strlen($bytes), 'fp-v2');
    $chunks->append($session['id'], $this->user->id, 0, $bytes);

    $component = Livewire::test(MediaManager::class, ['inline' => true]);
    expect($component->instance()->replaceFile($media->id, $session['id'])['ok'])->toBeTrue();

    $media->refresh();
    expect($media->version)->toBe(2)->and($media->width)->toBe(500)
        ->and(MediaVersion::query()->where('media_id', $media->id)->value('path'))->toBe($oldPath);
    Storage::disk('public')->assertExists($oldPath);

    $component->call('restoreVersion', MediaVersion::query()->where('media_id', $media->id)->value('id'));
    expect($media->refresh()->width)->toBe(300)->and($media->version)->toBe(3);
});

it('saves an image edited in the browser over the file, as a new version', function () {
    $media = storeMedia(pngUpload('edit.png', 400, 300));
    $edited = pngUpload('edit.png', 200, 150);
    $bytes = file_get_contents($edited->getRealPath());
    $chunks = app(ChunkedUploads::class);
    $session = $chunks->start($this->user->id, 'edit.png', strlen($bytes), 'fp-edit');
    $chunks->append($session['id'], $this->user->id, 0, $bytes);

    Livewire::test(MediaManager::class, ['inline' => true])->call('saveEditedImage', $media->id, $session['id'], false);

    expect($media->refresh()->width)->toBe(200)->and($media->version)->toBe(2)->and($media->mime_type)->toBe('image/webp');
});

it('saves a named crop of an image', function () {
    $media = storeMedia(pngUpload('wide.png', 1600, 900));

    Livewire::test(MediaManager::class, ['inline' => true])->call('saveCuration', $media->id, 'og', ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]);

    $url = MediaLibrary::conversionUrl($media->refresh(), 'og');
    expect($url)->toContain('curation-og');
    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get(Conversions::path($media, 'og')));
    expect([$w, $h])->toBe([1200, 630]);
});

it('tags files, filters by tag and type, and finds them by tag name', function () {
    $cat = storeMedia(pngUpload('cat.png'));
    $dog = storeMedia(pngUpload('dog.png'));

    $component = Livewire::test(MediaManager::class, ['inline' => true])
        ->call('showDetails', $cat->id)
        ->set('edit.tags', ['Animals', 'Cute'])
        ->call('saveDetails');

    $tag = MediaTag::query()->where('slug', 'cute')->firstOrFail();

    $component->set('filters.tags', [$tag->id]);
    expect($component->instance()->items->pluck('id')->all())->toBe([$cat->id]);

    $component->set('filters.tags', [])->set('search', 'cute');
    expect($component->instance()->items->pluck('id')->all())->toBe([$cat->id]);

    $component->set('search', '')->set('filters.kind', 'pdf');
    expect($component->instance()->items)->toHaveCount(0);
});

it('finds images without alt text', function () {
    $withAlt = storeMedia();
    $withAlt->setTranslation('alt_text', 'en', 'A cat')->save();
    $without = storeMedia();

    $component = Livewire::test(MediaManager::class, ['inline' => true])->set('filters.missing_alt', true);
    expect($component->instance()->items->pluck('id')->all())->toBe([$without->id]);
});

it('hides private folders from others and asks for a password folder\'s password', function () {
    $other = TestUser::query()->create(['name' => 'Other']);
    $private = MediaFolder::query()->create(['name' => 'Mine', 'visibility' => 'private', 'created_by' => $this->user->id]);
    $locked = MediaFolder::query()->create(['name' => 'Locked', 'visibility' => 'password', 'password' => bcrypt('s3cret'), 'created_by' => $this->user->id]);
    storeMedia(null, $private->id);

    $this->actingAs($other);

    $component = Livewire::test(MediaManager::class, ['inline' => true]);
    expect($component->instance()->folders->pluck('name')->all())->toBe(['Locked']);

    $component->call('openFolder', $locked->id)->assertSet('lockedFolder', $locked->id)->assertSet('folderId', null);
    $component->call('unlockFolder', 'nope')->assertSet('folderId', null);
    $component->call('unlockFolder', 's3cret')->assertSet('folderId', $locked->id);
});

it('caps the unfinished chunked uploads one person may hold', function () {
    app(ChunkedUploads::class)->prune(-1); // sessions other tests left behind
    config(['media-library.security.max_open_uploads' => 2]);

    foreach (['a', 'b'] as $fp) {
        $this->postJson(route('media-library.uploads.start'), ['name' => 'a.png', 'size' => 10, 'fingerprint' => $fp])->assertOk();
    }

    $this->postJson(route('media-library.uploads.start'), ['name' => 'a.png', 'size' => 10, 'fingerprint' => 'c'])->assertStatus(429);
    // Resuming one already open still works.
    $this->postJson(route('media-library.uploads.start'), ['name' => 'a.png', 'size' => 10, 'fingerprint' => 'a'])->assertOk();
});

it('never names a duplicate that sits in a folder the person cannot see', function () {
    $other = TestUser::query()->create(['name' => 'Other']);
    $private = MediaFolder::query()->create(['name' => 'Mine', 'visibility' => 'private', 'created_by' => $this->user->id]);
    storeMedia(pngUpload('secret.png', 50, 50, [9, 9, 9]), $private->id);

    $this->actingAs($other);

    expect(storeMedia(pngUpload('mine.png', 50, 50, [9, 9, 9]))->original_filename)->toBe('mine.png');
});

it('locks the picking constraints against the browser', function () {
    expect(fn () => Livewire::test(MediaManager::class, ['inline' => true])->set('constraints', ['lock_folder' => false]))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('lets a picker field neither show nor take a file the person cannot see', function () {
    $other = TestUser::query()->create(['name' => 'Other']);
    $private = MediaFolder::query()->create(['name' => 'Mine', 'visibility' => 'private', 'created_by' => $this->user->id]);
    $hidden = storeMedia(null, $private->id);
    $visible = storeMedia();
    $this->actingAs($other);

    $field = new class('cover') extends MediaPickerField
    {
        public mixed $fake = null;

        public function getState(): mixed
        {
            return $this->fake;
        }

        public function getRecord(bool $withContainerRecord = true): ?Model
        {
            return null;
        }

        public function takes(array $records): bool
        {
            return $this->takesUnseen($records);
        }
    };

    expect($field->takes([$hidden]))->toBeTrue()->and($field->takes([$visible]))->toBeFalse();

    $field->fake = [$hidden->id, $visible->id];
    $urls = array_column($field->getPreviewItems(), 'url');
    expect($urls)->toHaveCount(2)->and(array_values(array_filter($urls)))->toHaveCount(1);
});

it('stops guessing a folder password after five wrong tries', function () {
    $other = TestUser::query()->create(['name' => 'Other']);
    $locked = MediaFolder::query()->create(['name' => 'Locked', 'visibility' => 'password', 'password' => bcrypt('s3cret'), 'created_by' => $this->user->id]);
    $this->actingAs($other);

    $component = Livewire::test(MediaManager::class, ['inline' => true])->call('openFolder', $locked->id);
    foreach (range(1, 5) as $try) {
        $component->call('unlockFolder', 'wrong'.$try);
    }

    $component->call('unlockFolder', 's3cret')->assertSet('folderId', null);
});

it('never shows the details or a download of a file in a folder the person cannot see', function () {
    $other = TestUser::query()->create(['name' => 'Other']);
    $private = MediaFolder::query()->create(['name' => 'Mine', 'visibility' => 'private', 'created_by' => $this->user->id]);
    $media = storeMedia(null, $private->id);

    $this->actingAs($other);
    $component = Livewire::test(MediaManager::class, ['inline' => true]);

    expect(fn () => $component->set('detailId', $media->id))->toThrow(CannotUpdateLockedPropertyException::class);
    Livewire::test(MediaManager::class, ['inline' => true])->call('showDetails', $media->id)->assertForbidden();
    Livewire::test(MediaManager::class, ['inline' => true])->call('download', $media->id)->assertForbidden();
    expect(Livewire::test(MediaManager::class, ['inline' => true])->set('selected', [$media->id])->instance()->selectedPreviews)->toBe([]);
});

it('enforces the field\'s limits while picking', function () {
    $a = storeMedia();
    $b = storeMedia();
    $c = storeMedia();

    Livewire::test(MediaManager::class)
        ->call('openPicker', 'gallery', true, [], ['max' => 2, 'min' => 2, 'accept' => ['image/*']])
        ->call('toggle', $a->id)
        ->call('confirm')
        ->assertDispatched('cf-media-toast', type: 'error')
        ->call('toggle', $b->id)
        ->call('toggle', $c->id)
        ->assertSet('selected', [$a->id, $b->id])
        ->call('confirm')
        ->assertDispatched('cf-media-picked', fn (string $name, array $params): bool => $params['ids'] === [$a->id, $b->id]);
});

it('refuses to choose an image without alt text when the field requires it', function () {
    $media = storeMedia();

    Livewire::test(MediaManager::class)
        ->call('openPicker', 'cover', false, [$media->id], ['require_alt' => true])
        ->call('confirm')
        ->assertNotDispatched('cf-media-picked')
        ->assertSet('detailId', $media->id);
});

it('runs a custom action on the selection', function () {
    $ran = [];
    MediaLibraryPlugin::make()->actions([
        MediaAction::make('stamp')->bulk()->action(function ($media) use (&$ran) {
            $ran = $media->pluck('id')->all();

            return 'Stamped';
        }),
    ]);

    $a = storeMedia();
    Livewire::test(MediaManager::class, ['inline' => true])
        ->set('selected', [$a->id])
        ->call('runAction', 'stamp')
        ->assertDispatched('cf-media-toast', type: 'success', message: 'Stamped');

    expect($ran)->toBe([$a->id]);
});

it('moves files into folders and never a folder into itself', function () {
    $parent = MediaFolder::query()->create(['name' => 'A']);
    $child = MediaFolder::query()->create(['name' => 'B', 'parent_id' => $parent->id]);
    $media = storeMedia();

    $component = Livewire::test(MediaManager::class, ['inline' => true])->call('moveTo', $child->id, [$media->id]);
    expect($media->fresh()->folder_id)->toBe($child->id);

    $component->call('moveFolder', $parent->id, $child->id)->assertDispatched('cf-media-toast', type: 'error');
    expect($parent->fresh()->parent_id)->toBeNull();
});
