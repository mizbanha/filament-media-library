<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\SpatieMedia;
use Mizbanha\FilamentMediaLibrary\Support\SpatieStorer;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

/*
| Spatie mode: the library's rows live in `library_media`, the files in Spatie's
| `media` table and disk. Built by hand here, the way the installer sets it up.
*/
beforeEach(function () {
    if (! interface_exists(HasMedia::class)) {
        $this->markTestSkipped('spatie/laravel-medialibrary is not installed.');
    }

    $this->app->register(MediaLibraryServiceProvider::class);

    config([
        'media-library.model' => SpatieMedia::class,
        'media-library.storer' => SpatieStorer::class,
        'media-library.tables.media' => 'library_media',
        'media-library.disk' => 'public',
        'media-library.processing.format' => 'original',
        'media-library.duplicates' => 'allow',
        'media-library.responsive.enabled' => false,
        'media-library.conversions' => ['thumb' => ['width' => 200, 'height' => 200, 'fit' => 'crop']],
        'media-library.queue_conversions_by_default' => false,
        'media-library.queue_connection_name' => 'sync',
    ]);
    config(['media-library' => array_merge(config('media-library'), ['disk_name' => 'public'])]);

    // The native-mode tables from the test setup make way for Spatie's `media`.
    Schema::disableForeignKeyConstraints();
    foreach (['media_taggables', 'mediables', 'media_versions', 'media'] as $table) {
        Schema::dropIfExists($table);
    }
    Schema::enableForeignKeyConstraints();

    (require __DIR__.'/../../vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();

    // The library's own table under its Spatie-mode name.
    MediaLibrary::flushSchemaCache();
    (require __DIR__.'/../../database/migrations/2026_11_09_100116_create_media_table.php')->up();
    Schema::table('library_media', fn (Blueprint $t) => $t->foreignId('folder_id')->nullable());
    MediaLibrary::flushSchemaCache();
});

it('stores library files through Spatie, with Spatie conversions', function () {
    $media = MediaLibrary::store(pngUpload('spatie.png', 800, 600), ['title' => ['en' => 'Through Spatie']], auth()->id(), null);

    expect($media)->toBeInstanceOf(SpatieMedia::class)
        ->and($media->getTable())->toBe('library_media')
        ->and($media->file())->not->toBeNull()
        ->and(MediaLibrary::url($media))->toContain('/storage/'.$media->file()->id.'/')
        ->and(MediaLibrary::path($media))->toBe($media->file()->getPathRelativeToRoot());
});
