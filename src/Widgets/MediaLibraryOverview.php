<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;

/**
 * The library at a glance on the dashboard: how much is stored, how many
 * images still lack alt text, licences running out, and the trash.
 */
class MediaLibraryOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 90;

    public static function canView(): bool
    {
        return MediaLibraryPlugin::canBrowse();
    }

    protected function getStats(): array
    {
        $query = MediaLibrary::query();
        $locale = app()->getLocale();

        $missingAlt = (clone $query)->where('mime_type', 'like', 'image/%')
            ->where(function ($q) use ($locale): void {
                $q->whereNull('alt_text')->orWhere('alt_text', '')->orWhere('alt_text', '{}');

                if (MediaLibrary::isTranslatable(new (MediaLibrary::model()), 'alt_text')) {
                    $q->orWhere(fn ($j) => $j->where('alt_text', 'like', '{%')->where('alt_text', 'not like', '%"'.$locale.'":"_%')->where('alt_text', 'not like', '%"'.$locale.'": "_%'));
                }
            })->count();

        $stats = [
            Stat::make(trans('media-library::media-library.widget.files'), number_format((clone $query)->count()))
                ->description(MediaManager::humanSize((int) (clone $query)->sum('size_bytes')))
                ->icon('heroicon-o-photo'),
            Stat::make(trans('media-library::media-library.widget.missing_alt'), number_format($missingAlt))
                ->description(trans('media-library::media-library.widget.missing_alt_hint'))
                ->color($missingAlt > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-eye-slash'),
        ];

        if (MediaLibrary::licenseEnabled() && MediaLibrary::hasColumn('license_expires_at')) {
            $expiring = (clone $query)->whereBetween('license_expires_at', [now()->toDateString(), now()->addDays((int) config('media-library.license.warn_days', 14))->toDateString()])->count();
            $expired = (clone $query)->whereDate('license_expires_at', '<', now()->toDateString())->count();

            $stats[] = Stat::make(trans('media-library::media-library.widget.licenses'), number_format($expiring))
                ->description(trans('media-library::media-library.widget.expired', ['count' => $expired]))
                ->color($expired > 0 ? 'danger' : ($expiring > 0 ? 'warning' : 'success'))
                ->icon('heroicon-o-scale');
        }

        if (MediaLibrary::trashEnabled()) {
            $stats[] = Stat::make(trans('media-library::media-library.widget.trash'), number_format(MediaLibrary::query()->onlyTrashed()->count()))
                ->description(trans('media-library::media-library.widget.trash_hint', ['days' => (int) config('media-library.trash.days', 30)]))
                ->icon('heroicon-o-trash');
        }

        return $stats;
    }
}
