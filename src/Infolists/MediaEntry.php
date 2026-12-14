<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Infolists;

use Closure;
use Filament\Infolists\Components\Entry;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;
use Mizbanha\FilamentMediaLibrary\Tables\MediaColumn;

/**
 * Library files on a record's view page: images in a grid that opens a
 * lightbox, PDFs inline, videos and audio in players, other files as
 * download cards — each with its caption and alt text.
 *
 *   MediaEntry::make('image_id')
 *   MediaEntry::make('gallery')->collection('gallery')->columns(4)
 *   MediaEntry::make('brochure_id')->pdfHeight(600)
 */
class MediaEntry extends Entry
{
    protected string $view = 'media-library::entries.media';

    protected int|Closure $gridColumns = 3;

    protected int|Closure $pdfHeight = 480;

    protected bool|Closure $showDetails = true;

    public function collection(string $name): static
    {
        $this->state(function (Model $record) use ($name): array {
            if (! in_array(HasMediaLibrary::class, class_uses_recursive($record), true)) {
                return [];
            }

            return $record->getMedia($name)->all();
        });

        return $this;
    }

    public function gridColumns(int|Closure $count): static
    {
        $this->gridColumns = $count;

        return $this;
    }

    public function pdfHeight(int|Closure $height): static
    {
        $this->pdfHeight = $height;

        return $this;
    }

    /** Caption, alt text, size and a download link under each file. */
    public function showDetails(bool|Closure $condition = true): static
    {
        $this->showDetails = $condition;

        return $this;
    }

    public function getGridColumns(): int
    {
        return max(1, (int) $this->evaluate($this->gridColumns));
    }

    public function getPdfHeight(): int
    {
        return (int) $this->evaluate($this->pdfHeight);
    }

    public function shouldShowDetails(): bool
    {
        return (bool) $this->evaluate($this->showDetails);
    }

    /** @return list<array<string, mixed>> */
    public function getItems(): array
    {
        return MediaColumn::itemsFrom($this->getState(), 'medium');
    }
}
