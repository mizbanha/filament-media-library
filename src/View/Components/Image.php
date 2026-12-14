<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;

/**
 * A responsive <img> for the site:
 *
 *   <x-media-library::image :media="$post->cover_id" conversion="large" sizes="(min-width: 1024px) 50vw, 100vw" class="rounded-xl" />
 *   <x-media-library::image :media="$product->image" curation="square" />
 *
 * srcset from the responsive sizes, width/height to avoid layout shift, the
 * alt text in the page's language, lazy loading, and a blurred placeholder
 * until the real image arrives. `figure` adds a <figure> with the caption.
 */
class Image extends MediaComponent
{
    public function __construct(
        Model|int|string|null $media = null,
        public ?string $conversion = null,
        public ?string $curation = null,
        public string $sizes = '100vw',
        public bool $lazy = true,
        public bool $placeholder = true,
        public bool $figure = false,
        public ?string $alt = null,
    ) {
        parent::__construct($media);
    }

    public function src(): ?string
    {
        if ($this->curation !== null) {
            return MediaLibrary::conversionUrl($this->record, $this->curation);
        }

        return $this->url($this->conversion);
    }

    public function srcset(): string
    {
        return $this->curation === null && $this->conversion === null ? MediaLibrary::srcset($this->record) : '';
    }

    public function placeholderUrl(): ?string
    {
        return $this->placeholder && $this->lazy ? Conversions::placeholder($this->record) : null;
    }

    /** @return array{0: int|null, 1: int|null} */
    public function dimensions(): array
    {
        $name = $this->curation ?? $this->conversion;

        if ($name !== null) {
            $curation = Conversions::curations($this->record)[$name] ?? null;
            $entry = $curation ?? (Conversions::stored($this->record)[$name] ?? null);

            if (is_array($entry) && ! empty($entry['width']) && ! empty($entry['height'])) {
                return [(int) $entry['width'], (int) $entry['height']];
            }
        }

        return [$this->record->getAttribute('width'), $this->record->getAttribute('height')];
    }

    public function render(): View
    {
        return view('media-library::components.image');
    }
}
