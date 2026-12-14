<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Mizbanha\FilamentMediaLibrary\Tables\MediaColumn;
use Mizbanha\FilamentMediaLibrary\Tests\TestPost;

beforeEach(function () {
    Schema::create('test_posts', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->timestamps();
    });
});

it('attaches library files to any model in ordered collections', function () {
    $post = TestPost::query()->create();
    [$a, $b, $c] = [storeMedia(), storeMedia(), storeMedia()];

    $post->attachMedia([$b->id, $a->id], 'gallery');
    $post->attachMedia($c->id, 'cover');

    expect($post->getMedia('gallery')->pluck('id')->all())->toBe([$b->id, $a->id])
        ->and($post->getFirstMedia('cover')->id)->toBe($c->id)
        ->and($post->getFirstMediaUrl('cover', 'thumb'))->toContain('thumb');

    $post->syncMedia([$a->id], 'gallery');
    expect($post->getMedia('gallery')->pluck('id')->all())->toBe([$a->id]);
});

it('applies a collection\'s rules', function () {
    $post = TestPost::query()->create();
    $ids = [storeMedia()->id, storeMedia()->id, storeMedia()->id, storeMedia()->id];

    expect(fn () => $post->syncMedia($ids, 'gallery'))->toThrow(ValidationException::class);

    // single(): the last one wins.
    $post->attachMedia([$ids[0], $ids[1]], 'cover');
    expect($post->getMedia('cover')->pluck('id')->all())->toBe([$ids[1]]);
});

it('counts an attachment as a use', function () {
    MediaUsage::flush();
    $post = TestPost::query()->create();
    $media = storeMedia();
    $post->attachMedia($media->id, 'gallery');

    expect(MediaUsage::isUsed($media))->toBeTrue()
        ->and(MediaUsage::describe($media)[0])->toContain('(1)');
});

it('renders responsive images, pictures and file links for the site', function () {
    $media = storeMedia(pngUpload('hero.png', 2000, 1000));
    $media->setTranslation('alt_text', 'en', 'A red hero')->save();

    $img = Blade::render('<x-media-library::image :media="$m" sizes="50vw" class="hero" />', ['m' => $media->refresh()]);
    expect($img)->toContain('srcset=')->toContain('alt="A red hero"')->toContain('width="2000"')->toContain('loading="lazy"')->toContain('class="hero"');

    $picture = Blade::render('<x-media-library::picture :media="$m" />', ['m' => $media]);
    expect($picture)->toContain('<source type="image/webp"');

    $link = Blade::render('<x-media-library::file :media="$id" />', ['id' => $media->id]);
    expect($link)->toContain('download');

    expect(Blade::render('<x-media-library::image :media="999" />'))->toBe('');
});

it('renders on-the-fly sizes only through signed links', function () {
    $media = storeMedia(pngUpload('r.png', 800, 600));
    $url = MediaLibrary::renderUrl($media, ['w' => 200, 'h' => 200, 'fit' => 'crop', 'fm' => 'webp']);

    $this->get($url)->assertOk();
    $this->get(str_replace('w-200', 'w-2000', $url))->assertForbidden();
});

it('never decodes a rendition source over the pixel limit', function () {
    $media = storeMedia(pngUpload('big.png', 800, 600));
    config(['media-library.security.max_pixels' => 1000]);

    $this->get(MediaLibrary::renderUrl($media, ['w' => 100]))->assertStatus(422);
});

it('keeps the renditions of a private image private, behind an expiring link', function () {
    $media = storeMedia(pngUpload('p.png', 800, 600));
    $media->forceFill(['visibility' => 'private'])->save();
    $url = MediaLibrary::renderUrl($media, ['w' => 200, 'h' => 200]);

    expect($url)->toContain('expires=');

    // The visibility passed to put(): Windows' local adapter cannot report "private" back.
    $real = Storage::disk('public');
    $disk = Mockery::mock($real);
    $disk->shouldReceive('put')->withArgs(fn (string $path, $contents, $options = []): bool => str_contains($path, 'render-') && $options === 'private')
        ->once()->andReturnUsing(fn (...$args) => $real->put(...$args));
    Storage::set('public', $disk);

    $this->get($url)->assertOk();
});

it('serves private files only through expiring signed links', function () {
    $media = storeMedia();
    $media->forceFill(['visibility' => 'private'])->save();

    $url = MediaLibrary::url($media);

    expect($url)->toContain('signature=');
    $this->get(preg_replace('/signature=[^&]+/', 'signature=bad', $url))->assertForbidden();
});

it('turns ids, lists and records into table previews', function () {
    [$a, $b] = [storeMedia(), storeMedia()];

    expect(MediaColumn::itemsFrom($a->id))->toHaveCount(1)
        ->and(MediaColumn::itemsFrom([$b->id, $a->id])[0]['id'])->toBe($b->id)
        ->and(MediaColumn::itemsFrom(json_encode([$a->id])))->toHaveCount(1)
        ->and(MediaColumn::itemsFrom(null))->toBe([]);
});

it('adds only nullable feature columns to a host table, and switches features off without them', function () {
    Schema::create('host_media', function (Blueprint $t) {
        $t->id();
        $t->string('disk');
        $t->string('directory')->nullable();
        $t->string('filename');
    });
    config(['media-library.model' => HostMedia::class]);
    MediaLibrary::flushSchemaCache();

    expect(MediaLibrary::hasColumn('focal_x'))->toBeFalse()->and(MediaLibrary::focalPointEnabled())->toBeFalse();

    (require __DIR__.'/../../database/migrations/2026_11_09_100116_create_media_table.php')->up();
    MediaLibrary::flushSchemaCache();

    expect(MediaLibrary::hasColumn('focal_x'))->toBeTrue()->and(MediaLibrary::hasColumn('filename'))->toBeTrue();
});

class HostMedia extends Model
{
    protected $table = 'host_media';
}
