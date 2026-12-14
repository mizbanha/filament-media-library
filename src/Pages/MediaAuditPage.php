<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaAudit;
use UnitEnum;

/**
 * The library's audit log: who uploaded, changed, replaced, moved, deleted or
 * restored what, and when. Visible to whoever may delete library files (the
 * policy's deleteAny) — or define the `media-library.view-audit` gate.
 */
class MediaAuditPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'media-library::audit-page';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return Gate::has('media-library.view-audit')
            ? Gate::allows('media-library.view-audit')
            : $user->can('deleteAny', MediaLibrary::model());
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return trim((string) (config('media-library.navigation.slug') ?: 'media-library'), '/').'-audit';
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) config('media-library.navigation.enabled', false);
    }

    public static function getNavigationLabel(): string
    {
        return trans('media-library::media-library.audit.title');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return config('media-library.navigation.group');
    }

    public static function getNavigationIcon(): string|BackedEnum|null
    {
        return 'heroicon-o-clipboard-document-list';
    }

    public static function getNavigationSort(): ?int
    {
        $sort = config('media-library.navigation.sort');

        return is_numeric($sort) ? (int) $sort + 1 : null;
    }

    public function getTitle(): string
    {
        return trans('media-library::media-library.audit.title');
    }

    public function table(Table $table): Table
    {
        $events = collect(['uploaded', 'updated', 'replaced', 'deleted', 'restored', 'moved', 'folder_created', 'folder_renamed', 'folder_moved', 'folder_deleted', 'folder_access'])
            ->mapWithKeys(fn (string $e): array => [$e => trans('media-library::media-library.audit.events.'.$e)])->all();

        return $table
            ->query(MediaAudit::query()->with('user'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(trans('media-library::media-library.audit.when'))
                    ->formatStateUsing(fn ($state): string => MediaLibrary::formatDate($state))->sortable(),
                TextColumn::make('event')->label(trans('media-library::media-library.audit.event'))
                    ->badge()->formatStateUsing(fn (string $state): string => $events[$state] ?? $state)
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'deleted') => 'danger',
                        $state === 'uploaded', $state === 'restored' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('media_id')->label(trans('media-library::media-library.audit.file'))
                    ->formatStateUsing(function ($state, MediaAudit $record): string {
                        $media = $state ? MediaLibrary::queryWithTrashed()->find($state) : null;

                        return $media !== null ? MediaLibrary::label($media) : (string) ($record->changes['name'] ?? ($state ? '#'.$state : '—'));
                    })->placeholder('—'),
                TextColumn::make('user.name')->label(trans('media-library::media-library.audit.user'))->placeholder('—'),
                // Built from the record: an array state would be listed item by item.
                TextColumn::make('details')->label(trans('media-library::media-library.audit.details'))
                    ->state(fn (MediaAudit $record): string => collect((array) $record->changes)
                        ->map(fn ($v, $k): string => $k.': '.(is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)))
                        ->implode(' · '))
                    ->wrap()->limit(120),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label(trans('media-library::media-library.audit.event'))->options($events),
            ]);
    }
}
