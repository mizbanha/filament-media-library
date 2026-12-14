<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Captions;

/**
 * A download link with the file's name, type and size; videos, audio and PDFs
 * can be shown inline instead (`player`):
 *
 *   <x-media-library::file :media="$doc->file_id" />
 *   <x-media-library::file :media="$lesson->video_id" player />
 *   <x-media-library::file :media="$lesson->video_id" player transcript />  (the transcript below, collapsible)
 */
class File extends MediaComponent
{
    public function __construct(Model|int|string|null $media = null, public bool $player = false, public ?string $label = null, public bool $transcript = false)
    {
        parent::__construct($media);
    }

    public function kind(): string
    {
        return MediaLibrary::kind($this->record);
    }

    public function name(): string
    {
        return $this->label ?? MediaLibrary::label($this->record);
    }

    public function size(): string
    {
        return MediaManager::humanSize((int) $this->record->getAttribute('size_bytes'));
    }

    public function poster(): ?string
    {
        return MediaLibrary::conversionUrl($this->record, 'poster', false);
    }

    /** The file's WebVTT tracks (Support\Captions), with URLs a browser may load. */
    public function captions(): array
    {
        return Captions::forDisplay($this->record);
    }

    /** The transcript in the current language, when there is one. */
    public function transcriptText(): ?string
    {
        if (! Captions::transcriptsEnabled()) {
            return null;
        }

        $text = MediaLibrary::isTranslatable($this->record, 'transcript')
            ? $this->record->getTranslation('transcript', app()->getLocale())
            : $this->record->getAttribute('transcript');

        return filled($text) ? (string) $text : null;
    }

    public function render(): View
    {
        return view('media-library::components.file');
    }
}
