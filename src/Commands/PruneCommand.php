<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\AutoFolders;
use Mizbanha\FilamentMediaLibrary\Support\ChunkedUploads;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;

/**
 * php artisan media-library:prune (scheduled daily) — empties the trash of
 * files deleted more than `trash.days` ago (never one that is in use again)
 * and drops abandoned chunked uploads.
 */
final class PruneCommand extends Command
{
    protected $signature = 'media-library:prune';

    protected $description = 'Empty old trash and abandoned uploads';

    public function handle(ChunkedUploads $chunks): int
    {
        $days = (int) config('media-library.trash.days', 30);
        $purged = 0;

        if ($days > 0 && MediaLibrary::trashEnabled()) {
            MediaLibrary::model()::onlyTrashed()
                ->where('deleted_at', '<', now()->subDays($days))
                ->chunkById(100, function ($items) use (&$purged): void {
                    foreach ($items as $media) {
                        if (! MediaUsage::isUsed($media)) {
                            $media->forceDelete();
                            $purged++;
                        }
                    }
                });
        }

        $abandoned = $chunks->prune(24);
        $folders = config('media-library.auto_folders.prune_empty', true) ? app(AutoFolders::class)->pruneEmpty() : 0;

        $this->info("Trash: {$purged} file(s) deleted for good. Uploads: {$abandoned} abandoned piece(s) removed. Empty auto folders: {$folders} removed.");

        return self::SUCCESS;
    }
}
