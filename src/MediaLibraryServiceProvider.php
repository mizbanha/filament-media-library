<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary;

use Filament\Panel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\Support\AuditLog;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;
use Mizbanha\FilamentMediaLibrary\Support\Versions;
use Throwable;

/**
 * Wires the library into a Filament app without the app having to know it is
 * there: the plugin attaches itself to every panel, the host's image field
 * factory (if it exposes one) is handed the library field, and the routes,
 * commands, Blade components and audit log are registered.
 */
final class MediaLibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfig();

        $this->app->singleton(FolderAccess::class);

        // Before any panel is built: package providers register ahead of the
        // application's own, so this runs before the host's PanelProvider.
        Panel::configureUsing(function (Panel $panel): void {
            if (MediaLibrary::enabled() && ! $panel->hasPlugin('media-library')) {
                $panel->plugin(MediaLibraryPlugin::make());
            }
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'media-library');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'media-library');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->publishes([__DIR__.'/../config/media-library.php' => config_path('media-library.php')], 'media-library-config');
        $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'media-library-migrations');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/media-library')], 'media-library-views');
        $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/media-library')], 'media-library-translations');

        Livewire::component('media-library-manager', MediaManager::class);

        Blade::componentNamespace('Mizbanha\\FilamentMediaLibrary\\View\\Components', 'media-library');

        if ($this->app->runningInConsole()) {
            $this->commands([
                Commands\InstallCommand::class,
                Commands\DoctorCommand::class,
                Commands\RegenerateCommand::class,
                Commands\PruneCommand::class,
                Commands\LicenseCheckCommand::class,
                Commands\TagsMigrateCommand::class,
                Commands\SourcesCommand::class,
                Commands\SyncCommand::class,
            ]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                if (config('media-library.schedule', true)) {
                    $schedule->command('media-library:prune')->daily()->withoutOverlapping();
                    $schedule->command('media-library:licenses')->dailyAt('08:00');
                }
            });
        }

        Event::subscribe(AuditLog::class);

        // Super admins usually pass every ability through Gate::before.
        Gate::define('media-library.bypass-folder-access', fn ($user): bool => false);

        if (MediaLibrary::enabled()) {
            $this->registerFieldResolver();
            $this->cleanUpDerivedFiles();
        }

        $this->followDiskSources();
        Support\Sources::watch(Models\Media::class);
    }

    /**
     * In a disk source (Support\Disk\DiskSource) what the library does to a file
     * or folder is done on the disk too — except while the index reads the disk.
     */
    private function followDiskSources(): void
    {
        $on = fn (): bool => Support\Disk\DiskSource::active() && ! Support\Disk\DiskSource::$syncing;
        $disk = fn (): Support\Disk\DiskSource => app(Support\Disk\DiskSource::class);

        Models\Media::saving(fn (Model $media) => $on() ? $disk()->relocate($media) : null);
        Models\Media::saved(function (Model $media) use ($on, $disk): void {
            if ($on() && $media->wasChanged(Support\Disk\DiskSource::SIDECAR_FIELDS)) {
                $disk()->writeSidecar($media);
            }
        });
        Models\Media::deleted(fn (Model $media) => $on() && (! method_exists($media, 'isForceDeleting') || $media->isForceDeleting()) ? $disk()->deleteSidecar($media) : null);
        Models\MediaFolder::created(fn (Models\MediaFolder $folder) => $on() ? $disk()->folderCreated($folder) : null);
        Models\MediaFolder::updating(fn (Models\MediaFolder $folder) => $on() ? $disk()->folderChanged($folder) : null);
        Models\MediaFolder::deleting(fn (Models\MediaFolder $folder) => $on() ? $disk()->folderDeleting($folder) : null);
    }

    /**
     * When a record is really deleted (not trashed): its conversions, crops
     * and versions go too; the package's own model also removes its file
     * (a host model keeps doing whatever it already did with the original).
     */
    private function cleanUpDerivedFiles(): void
    {
        try {
            $model = MediaLibrary::model();
        } catch (Throwable) {
            return;
        }

        if (! class_exists($model)) {
            return;
        }

        $forced = fn (Model $m): bool => ! method_exists($m, 'isForceDeleting') || ! in_array(SoftDeletes::class, class_uses_recursive($m), true) || $m->isForceDeleting();

        $model::deleting(function (Model $media) use ($forced): void {
            if ($forced($media)) {
                app(Versions::class)->purge($media);
            }
        });

        $model::deleted(function (Model $media) use ($forced): void {
            if (! $forced($media)) {
                return;
            }

            try {
                app(Conversions::class)->purge($media);

                // Native tag rows go with the record (foreign key); spatie/laravel-tags pivots are polymorphic.
                if (config('media-library.tags.driver', 'native') !== 'native' && MediaLibrary::tagsEnabled()) {
                    MediaLibrary::tags()->sync($media, []);
                }

                if ($media instanceof Models\Media && ! $media instanceof Models\SpatieMedia) {
                    Storage::disk((string) $media->getAttribute('disk'))->delete(MediaLibrary::path($media));
                }
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * The host's config/media-library.php over the package defaults, nested
     * blocks merged key by key (Laravel's mergeConfigFrom only merges the top
     * level, so a host setting just `processing.format` would lose the rest of
     * `processing`). Lists — accepted types, aspect ratios — are replaced whole.
     */
    private function mergeConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');
        $config->set('media-library', self::merge(require __DIR__.'/../config/media-library.php', (array) $config->get('media-library', [])));
    }

    /**
     * @param  array<array-key, mixed>  $defaults
     * @param  array<array-key, mixed>  $host
     * @return array<array-key, mixed>
     */
    private static function merge(array $defaults, array $host): array
    {
        foreach ($host as $key => $value) {
            $defaults[$key] = is_array($value) && ! array_is_list($value) && is_array($defaults[$key] ?? null) && ! array_is_list($defaults[$key])
                ? self::merge($defaults[$key], $value)
                : $value;
        }

        return $defaults;
    }

    /**
     * Hosts that build their image fields through one factory can expose a
     * static hook taking a resolver; `media-library.field_hook` names it, e.g.
     * [App\Filament\Support\MediaPicker::class, 'resolveUsing'].
     */
    private function registerFieldResolver(): void
    {
        $hook = config('media-library.field_hook');

        if (! is_array($hook) || ! is_callable($hook)) {
            return;
        }

        $hook(fn (string $name): Forms\MediaPickerField => Forms\MediaPickerField::make($name));
    }
}
