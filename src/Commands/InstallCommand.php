<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Spatie\MediaLibrary\HasMedia;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * php artisan media-library:install
 *
 * Publishes the config with the chosen storage mode, runs the migrations and
 * links the public disk — the five minutes between "composer require" and a
 * working library.
 */
final class InstallCommand extends Command
{
    protected $signature = 'media-library:install
        {--mode= : native, custom or spatie}
        {--model= : the host media model (custom mode)}
        {--no-migrate : do not run the migrations}
        {--force : overwrite an existing config/media-library.php}';

    protected $description = 'Install the media library: config, migrations and storage link';

    public function handle(): int
    {
        $mode = $this->option('mode') ?: ($this->input->isInteractive() ? select(
            label: 'Where should library files be recorded?',
            options: [
                'native' => 'The package model and tables (recommended for new projects)',
                'custom' => 'My existing media model (the package only adds optional columns)',
                'spatie' => 'spatie/laravel-medialibrary (files stored through Spatie)',
            ],
            default: 'native',
        ) : 'native');

        if ($mode === 'spatie' && ! interface_exists(HasMedia::class)) {
            $this->error('Spatie mode needs spatie/laravel-medialibrary: composer require spatie/laravel-medialibrary');

            return self::FAILURE;
        }

        $target = config_path('media-library.php');

        if (File::exists($target) && ! $this->option('force') && ! ($this->input->isInteractive() && confirm('config/media-library.php exists. Overwrite it?', false))) {
            $this->warn('Kept the existing config/media-library.php.');
        } else {
            $config = (string) File::get(__DIR__.'/../../config/media-library.php');
            $config = $this->applyMode($config, (string) $mode);
            File::put($target, $config);
            $this->info("Config written ({$mode} mode): config/media-library.php");
        }

        if ($mode === 'spatie') {
            $this->call('vendor:publish', ['--provider' => 'Spatie\\MediaLibrary\\MediaLibraryServiceProvider', '--tag' => 'medialibrary-migrations']);
        }

        if (! $this->option('no-migrate')) {
            $this->call('config:clear');
            $this->call('migrate');
        }

        if (! File::exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        $this->newLine();
        $this->line('  The library is added to every Filament panel automatically.');
        $this->line('  Use it in a form:   <fg=cyan>MediaPickerField::make(\'image_id\')</>');
        $this->line('  In a table:         <fg=cyan>MediaColumn::make(\'image_id\')</>');
        $this->line('  Check the setup:    <fg=cyan>php artisan media-library:doctor</>');
        $this->line('  Thumbnails are made by a queue worker (or set conversions_queue to "sync").');

        return self::SUCCESS;
    }

    private function applyMode(string $config, string $mode): string
    {
        return match ($mode) {
            'custom' => str_replace(
                "env('MEDIA_LIBRARY_MODEL', Media::class)",
                "env('MEDIA_LIBRARY_MODEL', \\".ltrim((string) ($this->option('model') ?: 'App\\Models\\Media'), '\\').'::class)',
                $config,
            ),
            'spatie' => str_replace(
                ["env('MEDIA_LIBRARY_MODEL', Media::class)", "'storer' => BasicStorer::class", "'media' => 'media',"],
                ["env('MEDIA_LIBRARY_MODEL', \\Mizbanha\\FilamentMediaLibrary\\Models\\SpatieMedia::class)", "'storer' => \\Mizbanha\\FilamentMediaLibrary\\Support\\SpatieStorer::class", "'media' => 'library_media', // Spatie's own table is `media`"],
                $config,
            ),
            default => $config,
        };
    }
}
