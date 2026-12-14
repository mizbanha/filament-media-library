<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Every library event carries the same payload: the media record, who did it
 * and what changed. Support\AuditLog writes them to the audit log; hosts can
 * listen to any of them (Event::listen(MediaUploaded::class, …)).
 */
abstract class MediaLibraryEvent
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $changes
     */
    public function __construct(
        public readonly ?Model $media,
        public readonly ?int $userId = null,
        public readonly array $changes = [],
        public readonly ?int $folderId = null,
    ) {}

    /** The short name written to the audit log: "uploaded", "moved", … */
    public function name(): string
    {
        return strtolower((string) preg_replace('/^Media|^Folder/', '', class_basename(static::class))) ?: 'event';
    }
}
