<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Pages\MediaAuditPage;
use Mizbanha\FilamentMediaLibrary\Pages\MediaLibraryPage;
use Mizbanha\FilamentMediaLibrary\Support\MediaAction;
use Mizbanha\FilamentMediaLibrary\Widgets\MediaLibraryOverview;

/**
 * Everything the library adds to a panel, through render hooks: styles in
 * <head>, the modal (once) at the end of <body>, a toolbar button, "add from
 * library" on configured tables, and — when enabled — the library page, the
 * audit-log page and the dashboard widget.
 *
 * Added to every panel automatically; register it yourself to configure it:
 *   $panel->plugin(MediaLibraryPlugin::make()->actions([...])->widget())
 */
final class MediaLibraryPlugin implements Plugin
{
    /** @var array<string, MediaAction> */
    private static array $actions = [];

    private bool $widget = false;

    /** Panels already wired: the plugin is added automatically and may be added again by hand. */
    private static array $wired = [];

    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return 'media-library';
    }

    /**
     * Buttons of your own on files and selections (see Support\MediaAction).
     *
     * @param  list<MediaAction>  $actions
     */
    public function actions(array $actions): static
    {
        foreach ($actions as $action) {
            self::$actions[$action->name] = $action;
        }

        return $this;
    }

    /** @return array<string, MediaAction> */
    public static function registeredActions(): array
    {
        return self::$actions;
    }

    /** Add the library overview widget (files, size, missing alt text, expiring licences) to the dashboard. */
    public function widget(bool $condition = true): static
    {
        $this->widget = $condition;

        return $this;
    }

    public function register(Panel $panel): void
    {
        // Added twice (automatically, then by the host to configure it): the
        // second time only adds what the first did not.
        if (isset(self::$wired[spl_object_id($panel)])) {
            if ($this->widget) {
                $panel->widgets([MediaLibraryOverview::class]);
            }

            return;
        }

        self::$wired[spl_object_id($panel)] = true;

        $panel
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => self::canBrowse() ? self::styles() : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('media-library::scripts')->render()
                .(self::canBrowse() ? Blade::render("@livewire('media-library-manager')") : ''))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => config('media-library.toolbar_button', true) && self::canBrowse()
                ? view('media-library::toolbar-button')->render()
                : '');

        $pages = [];

        if (config('media-library.navigation.enabled', false)) {
            $pages[] = MediaLibraryPage::class;
        }

        if (config('media-library.audit.page', true) && config('media-library.audit.enabled', true) && config('media-library.audit.driver', 'table') === 'table') {
            $pages[] = MediaAuditPage::class;
        }

        if ($pages !== []) {
            $panel->pages($pages);
        }

        if ($this->widget || config('media-library.widget', false)) {
            $panel->widgets([MediaLibraryOverview::class]);
        }

        $attach = array_keys((array) config('media-library.attach', []));

        if ($attach !== []) {
            // Not scoped by Filament's hook scopes: matched on the rendering
            // component itself, which is unambiguous for relation managers.
            $panel->renderHook(TablesRenderHook::TOOLBAR_START, function () use ($attach): string {
                $component = Livewire::current();

                if (! $component || ! in_array($component::class, $attach, true)
                    || ! method_exists($component, 'getOwnerRecord') || ! self::canBrowse()) {
                    return '';
                }

                /** @var Model $owner */
                $owner = $component->getOwnerRecord();

                if (! Gate::allows('update', $owner)) {
                    return '';
                }

                return view('media-library::attach-button', [
                    // Encrypted, so the browser can carry it but never alter which
                    // table or record the chosen files are attached to.
                    'target' => 'attach:'.encrypt([$component::class, $owner::class, $owner->getKey()]),
                ])->render();
            });
        }
    }

    public function boot(Panel $panel): void {}

    public static function canBrowse(): bool
    {
        return auth()->user()?->can('viewAny', MediaLibrary::model()) ?? false;
    }

    private static function styles(): string
    {
        $css = @file_get_contents(__DIR__.'/../resources/dist/media-library.css');

        return $css === false ? '' : '<style data-media-library>'.$css.'</style>';
    }
}
