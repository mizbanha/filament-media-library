<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskSource;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Throwable;

/**
 * php artisan media-library:sources [--migrate] — every library source, where
 * it keeps its records and files; --migrate makes the tables of sources that
 * have their own (a table_prefix, another connection, a disk index).
 */
final class SourcesCommand extends Command
{
    protected $signature = 'media-library:sources {--migrate : Create the tables of sources that have their own}';

    protected $description = 'List the media library sources and create their tables';

    public function handle(): int
    {
        $rows = [];

        foreach (Sources::names() as $name) {
            $rows[] = Sources::using($name, function () use ($name): array {
                $ownTables = $name !== 'default' && (MediaLibrary::connection() !== Sources::using(null, fn () => MediaLibrary::connection())
                    || MediaLibrary::table() !== Sources::using(null, fn () => MediaLibrary::table()));

                if ($this->option('migrate') && $ownTables && Sources::driver($name) !== 'spatie' && Sources::driver($name) !== 'custom') {
                    DiskSource::migrate();
                }

                try {
                    $ready = MediaLibrary::schema()->hasTable(MediaLibrary::table());
                } catch (Throwable) {
                    $ready = false;
                }

                return [
                    $name,
                    Sources::label($name),
                    Sources::driver($name),
                    (string) config('media-library.disk'),
                    (MediaLibrary::connection() ?? 'default').' / '.MediaLibrary::table(),
                    $ready ? 'ready' : 'run --migrate',
                ];
            });
        }

        $this->table(['Source', 'Label', 'Driver', 'Disk', 'Connection / table', 'Tables'], $rows);

        return self::SUCCESS;
    }
}
