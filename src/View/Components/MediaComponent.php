<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\View\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/** The shared part of the front-end components: a record, or an id to look up. */
abstract class MediaComponent extends Component
{
    public ?Model $record;

    public function __construct(Model|int|string|null $media = null)
    {
        $this->record = match (true) {
            $media instanceof Model => $media,
            $media === null => null,
            default => MediaLibrary::resolve($media),
        };
    }

    public function shouldRender(): bool
    {
        return $this->record !== null;
    }

    public function url(?string $conversion = null): ?string
    {
        return $conversion === null ? MediaLibrary::url($this->record) : MediaLibrary::conversionUrl($this->record, $conversion);
    }

    public function altText(): string
    {
        return MediaLibrary::altText($this->record, app()->getLocale()) ?: (string) $this->record->getAttribute('alt_text');
    }

    public function caption(): string
    {
        return (string) $this->record->getAttribute('caption');
    }
}
