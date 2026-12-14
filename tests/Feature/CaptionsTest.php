<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Support\Captions;

function videoMedia(): Media
{
    Storage::disk('public')->put('media/clip.mp4', 'not really a video');

    return Media::query()->create([
        'uuid' => (string) Str::uuid(), 'disk' => 'public', 'directory' => 'media', 'filename' => 'clip.mp4',
        'original_filename' => 'clip.mp4', 'mime_type' => 'video/mp4', 'extension' => 'mp4', 'size_bytes' => 18,
        'is_active' => true, 'created_by' => auth()->id(),
    ]);
}

const SRT = "1\r\n00:00:01,000 --> 00:00:03,500\r\nسلام <script>alert(1)</script><b>دنیا</b>\r\n\r\n2\r\n00:00:04,000 --> 00:00:06,000\r\nخوش آمدید\r\n";

it('adds SRT subtitles as clean WebVTT, fills the transcript and plays them', function () {
    config(['media-library.translations.locales' => ['fa', 'en']]);
    $video = videoMedia();

    $component = Livewire::test(MediaManager::class, ['inline' => true])
        ->call('showDetails', $video->id)
        ->set('captionLang', 'fa')
        ->set('captionUpload', UploadedFile::fake()->createWithContent('subs.srt', SRT))
        ->call('addCaption')
        ->assertHasNoErrors();

    $track = Captions::all($video->refresh())[0];
    $vtt = Storage::disk('public')->get($track['path']);

    expect($track)->toMatchArray(['lang' => 'fa', 'default' => true])
        ->and($track['path'])->toContain('/captions/fa.vtt')
        ->and($vtt)->toStartWith("WEBVTT\n")->toContain('00:00:01.000 --> 00:00:03.500')->toContain('<b>دنیا</b>')->not->toContain('script')
        ->and($video->getTranslation('transcript', 'fa'))->toBe("سلام alert(1)دنیا\nخوش آمدید")
        ->and($component->get('edit.transcript.fa'))->toBe("سلام alert(1)دنیا\nخوش آمدید");

    // The library finds it by what is said in it.
    $component->set('search', 'خوش آمدید');
    expect($component->instance()->items->pluck('id')->all())->toBe([$video->id]);

    $html = Blade::render('<x-media-library::file :media="$m" player transcript />', ['m' => $video]);
    expect($html)->toContain('<track kind="captions"')->toContain('srclang="fa"')->toContain(' default')->toContain('خوش آمدید');

    // A second language; making it the default moves the flag.
    $component->set('captionLang', 'en')
        ->set('captionUpload', UploadedFile::fake()->createWithContent('en.vtt', "WEBVTT\n\n00:01.000 --> 00:02.000\nHello\n"))
        ->call('addCaption')
        ->call('defaultCaption', 'en');
    expect(collect(Captions::all($video->refresh()))->pluck('default', 'lang')->all())->toBe(['fa' => false, 'en' => true]);

    $component->call('removeCaption', 'fa');
    expect(Storage::disk('public')->exists($track['path']))->toBeFalse()
        ->and(collect(Captions::all($video->refresh()))->pluck('lang')->all())->toBe(['en']);
});

it('refuses what is not a subtitle file or a language code', function () {
    $video = videoMedia();

    Livewire::test(MediaManager::class, ['inline' => true])
        ->call('showDetails', $video->id)
        ->set('captionLang', 'fa')
        ->set('captionUpload', UploadedFile::fake()->createWithContent('notes.vtt', "just some text\n"))
        ->call('addCaption')
        ->assertHasErrors('captionUpload')
        ->set('captionLang', '../x')
        ->set('captionUpload', UploadedFile::fake()->createWithContent('subs.srt', SRT))
        ->call('addCaption')
        ->assertHasErrors('captionUpload');

    expect(Captions::all($video->refresh()))->toBe([]);
});

it('keeps the subtitles when the file turns private, and serves them signed', function () {
    config(['media-library.private.disk' => 'local']);
    Storage::fake('local');
    $video = videoMedia();

    Livewire::test(MediaManager::class, ['inline' => true])
        ->call('showDetails', $video->id)
        ->set('captionLang', 'en')
        ->set('captionUpload', UploadedFile::fake()->createWithContent('en.vtt', "WEBVTT\n\n00:01.000 --> 00:02.000\nHello\n"))
        ->call('addCaption')
        ->set('edit.visibility', 'private')
        ->call('saveDetails');

    $video->refresh();
    $path = Captions::path($video, 'en');
    expect($video->disk)->toBe('local')->and(Storage::disk('local')->exists($path))->toBeTrue();

    $url = Captions::forDisplay($video)[0]['url'];
    expect($url)->toContain('signature=');
    $this->get($url)->assertOk();

    $video->forceDelete();
    expect(Storage::disk('local')->exists($path))->toBeFalse();
});

it('converts and cleans subtitle text', function () {
    expect(Captions::toVtt('no cue here', 'vtt'))->toBeNull()
        ->and(Captions::toVtt("WEBVTT\n\n00:00.000 --> 00:01.000\n<img src=x onerror=alert(1)>hi <i>there</i>\n"))
        ->toBe("WEBVTT\n\n00:00.000 --> 00:01.000\nhi <i>there</i>\n")
        ->and(Captions::text("WEBVTT\n\nNOTE x\n\n1\n00:00.000 --> 00:01.000\nA\n\n00:01.000 --> 00:02.000\nA\nB\n"))->toBe("A\nB");
});
