<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\TinyEditor;

use AmidEsfahani\FilamentTinyEditor\MediaPickers\Contracts\MediaPicker;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;

/**
 * The library as amidesfahani/filament-tinyeditor's media picker: a "mediapicker" toolbar button (images go in with
 * their alt text in the app's language, other files as links) and the browse button of the image, media and link
 * dialogs.
 *
 *   TinyEditor::make('content')
 *       ->mediaPicker(MediaLibraryPicker::make()->conversion('large'))
 *       ->fileAttachmentProvider(MediaLibraryAttachmentProvider::make())
 */
final class MediaLibraryPicker implements MediaPicker
{
    /** @var list<string>|null */
    private ?array $acceptedTypes = null;

    private ?string $conversion = null;

    public static function make(): self
    {
        return new self;
    }

    /** @param  list<string>|null  $types  as in MediaPickerField::acceptedTypes() */
    public function acceptedTypes(?array $types): self
    {
        $this->acceptedTypes = $types;

        return $this;
    }

    /** Insert images at this conversion (a key of `media-library.conversions`) instead of the original. */
    public function conversion(?string $name): self
    {
        $this->conversion = $name;

        return $this;
    }

    public function isAvailable(): bool
    {
        // The picker modal is rendered on panel pages, for people who may browse the library.
        return MediaLibraryPlugin::canBrowse();
    }

    public function getOpenEvent(): string
    {
        return 'cf-media-open';
    }

    public function getPickedEvent(): string
    {
        return 'cf-media-picked';
    }

    public function getConstraints(): array
    {
        return array_filter(['accept' => $this->acceptedTypes]);
    }

    public function toHtml(array $ids): string
    {
        $html = '';

        foreach ($this->resolve($ids) as $media) {
            $html .= MediaLibrary::isImage($media)
                ? '<img src="'.e($this->src($media)).'" alt="'.e($this->alt($media)).'">'
                : '<p><a href="'.e((string) MediaLibrary::url($media)).'" target="_blank" rel="noopener">'.e(MediaLibrary::label($media)).'</a></p>';
        }

        return $html;
    }

    public function toLink(int|string $id): ?array
    {
        $media = $this->resolve([$id])[0] ?? null;

        if ($media === null) {
            return null;
        }

        return [
            'url' => MediaLibrary::isImage($media) ? $this->src($media) : (string) MediaLibrary::url($media),
            'alt' => $this->alt($media),
            'title' => MediaLibrary::label($media),
            'text' => MediaLibrary::label($media),
        ];
    }

    /**
     * The ids come from the browser: keep only files this person may see, of the accepted types.
     *
     * @param  list<int|string>  $ids
     * @return list<Model>
     */
    private function resolve(array $ids): array
    {
        return array_values(array_filter(
            MediaLibrary::resolveMany($ids),
            fn (Model $media): bool => MediaLibrary::canView($media)
                && ($this->acceptedTypes === null || MediaLibrary::accepts((string) $media->getAttribute('mime_type'), (string) $media->getAttribute('extension'), $this->acceptedTypes)),
        ));
    }

    private function src(Model $media): string
    {
        return (string) ($this->conversion === null ? MediaLibrary::url($media) : MediaLibrary::conversionUrl($media, $this->conversion));
    }

    private function alt(Model $media): string
    {
        return MediaLibrary::altText($media, app()->getLocale()) ?: (string) $media->getAttribute('alt_text');
    }
}
