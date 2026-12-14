<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskIndex;
use Mizbanha\FilamentMediaLibrary\Support\Sources;

/**
 * php artisan media-library:sync {source} — read a disk source's whole disk into
 * its index (folders open lazily otherwise; search only finds what was read).
 */
final class SyncCommand extends Command
{
    protected $signature = 'media-library:sync {source : A source with driver "disk"}';

    protected $description = 'Read every directory of a disk source into the library';

    public function handle(DiskIndex $index): int
    {
        $source = (string) $this->argument('source');

        if (! Sources::exists($source) || Sources::driver($source) !== 'disk') {
            $this->error("[{$source}] is not a disk source (media-library.sources.*.driver = disk).");

            return self::FAILURE;
        }

        $counts = Sources::using($source, fn (): array => $index->syncAll());
        $this->info("{$counts['folders']} folder(s), {$counts['files']} file(s) in [{$source}].");

        return self::SUCCESS;
    }
}
