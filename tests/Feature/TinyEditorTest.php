<?php

use AmidEsfahani\FilamentTinyEditor\MediaPickers\Contracts\MediaPicker;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;
use Mizbanha\FilamentMediaLibrary\Tests\TestUser;
use Mizbanha\FilamentMediaLibrary\TinyEditor\MediaLibraryAttachmentProvider;
use Mizbanha\FilamentMediaLibrary\TinyEditor\MediaLibraryPicker;

// amidesfahani/filament-tinyeditor is an optional integration, not a dependency.
beforeEach(function () {
    if (! interface_exists(MediaPicker::class)) {
        $this->markTestSkipped('amidesfahani/filament-tinyeditor is not installed.');
    }
});

function someoneElsesPrivateFolder(): MediaFolder
{
    $owner = TestUser::query()->create(['name' => 'Owner']);
    $folder = MediaFolder::query()->create(['name' => 'Theirs', 'visibility' => 'private', 'created_by' => $owner->id]);
    app(FolderAccess::class)->flush();

    return $folder;
}

/** A Livewire temporary upload of these PNG bytes, as the editor's paste or drop leaves it. */
function tinyUpload(?string $bytes = null): TemporaryUploadedFile
{
    $name = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded(pngUpload('pasted.png'));
    FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($name), $bytes ?? (string) file_get_contents(pngUpload('pasted.png')->getRealPath()));

    return TemporaryUploadedFile::createFromLivewire($name);
}

it('inserts picked images with alt text and other files as links, skipping what the person may not see', function () {
    $image = storeMedia(pngUpload('hero.png'));
    $image->setTranslation('alt_text', 'en', 'A <red> hero')->save();
    $secret = storeMedia(pngUpload('secret.png'), someoneElsesPrivateFolder()->id);

    $html = MediaLibraryPicker::make()->toHtml([$image->id, $secret->id, 999999]);

    expect($html)->toStartWith('<img src="')
        ->toContain('alt="A &lt;red&gt; hero"')
        ->and(substr_count($html, '<img'))->toBe(1)
        ->and(MediaLibraryPicker::make()->toLink($secret->id))->toBeNull()
        ->and(MediaLibraryPicker::make()->toLink($image->id))->toMatchArray(['alt' => 'A <red> hero']);
});

it('keeps to its accepted types and sends them as constraints', function () {
    $image = storeMedia();
    $picker = MediaLibraryPicker::make()->acceptedTypes(['application/pdf']);

    expect($picker->toHtml([$image->id]))->toBe('')
        ->and($picker->getConstraints())->toBe(['accept' => ['application/pdf']])
        ->and(MediaLibraryPicker::make()->getConstraints())->toBe([])
        ->and($picker->getOpenEvent())->toBe('cf-media-open')
        ->and($picker->getPickedEvent())->toBe('cf-media-picked');
});

it('stores editor uploads in the library and reuses a duplicate', function () {
    $provider = MediaLibraryAttachmentProvider::make();
    $upload = tinyUpload();

    $id = $provider->saveUploadedFileAttachment($upload);
    $again = $provider->saveUploadedFileAttachment(tinyUpload((string) file_get_contents($upload->getRealPath())));

    expect($again)->toBe($id)
        ->and($provider->getFileAttachmentUrl($id))->toContain('/storage/')
        ->and($provider->getFileAttachmentUrl(999999))->toBeNull();
});

it('refuses editor uploads into a folder the person may not upload to', function () {
    MediaLibraryAttachmentProvider::make()->folder(someoneElsesPrivateFolder()->id)->saveUploadedFileAttachment(tinyUpload());
})->throws(ValidationException::class);
