<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Events\Dispatcher;
use Mizbanha\FilamentMediaLibrary\Events;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaAudit;
use Throwable;

/**
 * Writes every library event to the audit log: the package's own table, or
 * spatie/laravel-activitylog when `audit.driver` is "activitylog". Runs inside
 * whatever transaction the change itself ran in, so a rolled-back change
 * leaves no line behind.
 */
final class AuditLog
{
    public function subscribe(Dispatcher $events): void
    {
        foreach ([
            Events\MediaUploaded::class, Events\MediaUpdated::class, Events\MediaReplaced::class,
            Events\MediaDeleted::class, Events\MediaRestored::class, Events\MediaMoved::class,
            Events\FolderChanged::class,
        ] as $event) {
            $events->listen($event, [self::class, 'record']);
        }
    }

    public function record(Events\MediaLibraryEvent $event): void
    {
        if (! MediaLibrary::auditEnabled()) {
            return;
        }

        $userId = $event->userId ?? (auth()->id() === null ? null : (int) auth()->id());

        try {
            if (config('media-library.audit.driver') === 'activitylog' && function_exists('activity')) {
                $log = activity('media-library')->event($event->name())->withProperties($event->changes);

                if ($event->media !== null) {
                    $log->performedOn($event->media);
                }

                if ($userId !== null) {
                    $log->causedBy($userId);
                }

                $log->log($event->name());

                return;
            }

            if (! MediaLibrary::schema()->hasTable(MediaLibrary::tableName('audits'))) {
                return;
            }

            MediaAudit::query()->create([
                'tenant_id' => MediaLibrary::tenantId(),
                'media_id' => $event->media?->getKey(),
                'folder_id' => $event->folderId ?? $event->media?->getAttribute('folder_id'),
                'event' => $event->name(),
                'user_id' => $userId,
                'changes' => $event->changes === [] ? null : $event->changes,
                'ip' => request()->ip(),
            ]);
        } catch (Throwable $e) {
            // The log must never break the change it describes.
            report($e);
        }
    }
}
