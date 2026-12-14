<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;
use UnitEnum;

/**
 * The library as a page of its own in the panel's navigation, added by the
 * plugin when `media-library.navigation.enabled` is on. Label, group, icon,
 * sort and slug all come from that config block.
 */
class MediaLibraryPage extends Page
{
    protected string $view = 'media-library::page';

    public static function canAccess(): bool
    {
        return MediaLibraryPlugin::canBrowse();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return (string) (config('media-library.navigation.slug') ?: 'media-library');
    }

    public static function getNavigationLabel(): string
    {
        return (string) (config('media-library.navigation.label') ?: trans('media-library::media-library.title'));
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return config('media-library.navigation.group');
    }

    public static function getNavigationIcon(): string|BackedEnum|null
    {
        return config('media-library.navigation.icon') ?: 'heroicon-o-photo';
    }

    public static function getNavigationSort(): ?int
    {
        $sort = config('media-library.navigation.sort');

        return is_numeric($sort) ? (int) $sort : null;
    }

    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public function getSubheading(): ?string
    {
        return trans('media-library::media-library.subtitle_browse');
    }
}
