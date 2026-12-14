<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Events;

/** A folder was created, renamed, moved, deleted or had its access changed (changes.action). */
final class FolderChanged extends MediaLibraryEvent
{
    public function name(): string
    {
        return 'folder_'.($this->changes['action'] ?? 'changed');
    }
}
