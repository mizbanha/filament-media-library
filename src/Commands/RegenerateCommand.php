<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;

/** php artisan media-library:regenerate — rebuild thumbnails and sizes (after changing `conversions`). */
final class RegenerateCommand extends Command
{
    protected $signature = 'media-library:regenerate {ids?* : only these media ids} {--missing : only files without conversions}';

    protected $description = 'Regenerate conversions, responsive sizes and posters';

    public function handle(Conversions $conversions): int
    {
        $query = MediaLibrary::model()::query();

        if ($ids = $this->argument('ids')) {
            $query->whereKey($ids);
        }

        if ($this->option('missing') && MediaLibrary::hasColumn('conversions')) {
            $query->whereNull('conversions');
        }

        $bar = $this->output->createProgressBar((clone $query)->count());

        $query->chunkById(100, function ($items) use ($conversions, $bar): void {
            foreach ($items as $media) {
                $conversions->generate($media);
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine();

        return self::SUCCESS;
    }
}
