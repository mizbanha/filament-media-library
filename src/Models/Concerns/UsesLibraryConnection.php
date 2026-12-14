<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models\Concerns;

use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/** The library's own models live on `media-library.connection` (a source may point elsewhere). */
trait UsesLibraryConnection
{
    public function getConnectionName(): ?string
    {
        return $this->connection ?? MediaLibrary::connection();
    }

    /**
     * Eloquent hands a related model its parent's connection; only the library's
     * own models live there — a user, or a host's record, stays on its own.
     */
    protected function newRelatedInstance($class)
    {
        return tap(new $class, function ($instance): void {
            if (in_array(UsesLibraryConnection::class, class_uses_recursive($instance), true)) {
                $instance->setConnection($this->connection ?? $instance->getConnectionName());
            }
        });
    }
}
