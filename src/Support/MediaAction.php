<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A button the host adds to the library, on one file (details panel) and/or
 * on a selection (bulk bar):
 *
 *   MediaLibraryPlugin::make()->actions([
 *       MediaAction::make('cdn')
 *           ->label('Purge CDN')->icon('heroicon-m-bolt')
 *           ->bulk()
 *           ->visible(fn () => auth()->user()->isAdmin())
 *           ->action(fn (Collection $media) => Cdn::purge($media)),
 *   ]);
 *
 * The callback gets the chosen records (already checked against the policy's
 * `update`); a returned string is shown as the success message.
 */
final class MediaAction
{
    private string $label;

    private string $icon = 'heroicon-m-bolt';

    private string $color = 'gray';

    private bool $single = true;

    private bool $bulk = false;

    private bool $confirm = false;

    private ?Closure $visible = null;

    private ?Closure $action = null;

    private string $ability = 'update';

    public function __construct(public readonly string $name)
    {
        $this->label = ucfirst(str_replace(['-', '_'], ' ', $name));
    }

    public static function make(string $name): self
    {
        return new self($name);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function color(string $color): self
    {
        $this->color = $color;

        return $this;
    }

    /** Also on a selection; ->bulk(only: true) for the bulk bar alone. */
    public function bulk(bool $condition = true, bool $only = false): self
    {
        $this->bulk = $condition;
        $this->single = ! $only;

        return $this;
    }

    public function requiresConfirmation(bool $condition = true): self
    {
        $this->confirm = $condition;

        return $this;
    }

    public function visible(Closure $condition): self
    {
        $this->visible = $condition;

        return $this;
    }

    /** The policy ability each record must pass (default "update", "view" for read-only actions). */
    public function authorize(string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    /** @param  Closure(Collection<int, Model>): (string|null|void)  $action */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visible === null || (bool) ($this->visible)();
    }

    /** @param  Collection<int, Model>  $media */
    public function run(Collection $media): ?string
    {
        $result = $this->action === null ? null : ($this->action)($media);

        return is_string($result) ? $result : null;
    }

    public function ability(): string
    {
        return $this->ability;
    }

    /** @return array{name: string, label: string, icon: string, color: string, single: bool, bulk: bool, confirm: bool} */
    public function toArray(): array
    {
        return [
            'name' => $this->name, 'label' => $this->label, 'icon' => $this->icon, 'color' => $this->color,
            'single' => $this->single, 'bulk' => $this->bulk, 'confirm' => $this->confirm,
        ];
    }
}
