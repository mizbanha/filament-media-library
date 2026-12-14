<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Tables;

use Closure;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Sources;

/**
 * Library files in a table cell: thumbnails (or a file-type badge), stacked
 * when there are several, "+3" past the limit, a large preview on hover.
 *
 * The state can be a media id column, a list of ids (JSON), a relationship
 * returning media records, or a HasMediaLibrary collection:
 *
 *   MediaColumn::make('image_id')
 *   MediaColumn::make('gallery')->collection('gallery')->stacked()->limit(4)
 *   MediaColumn::make('cover')->circular()->size(48)
 */
class MediaColumn extends Column
{
    protected string $view = 'media-library::columns.media';

    protected ?string $collection = null;

    protected int|Closure $size = 40;

    protected bool|Closure $circular = false;

    protected bool|Closure $stacked = false;

    protected int|Closure $limit = 3;

    protected string|Closure|null $conversion = 'thumb';

    protected bool|Closure $showName = false;

    public function collection(string $name): static
    {
        $this->collection = $name;

        $this->getStateUsing(function (Model $record) use ($name): array {
            if (! in_array(HasMediaLibrary::class, class_uses_recursive($record), true)) {
                return [];
            }

            return $record->getMedia($name)->all();
        });

        return $this;
    }

    public function size(int|Closure $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function circular(bool|Closure $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    public function stacked(bool|Closure $condition = true): static
    {
        $this->stacked = $condition;

        return $this;
    }

    public function limit(int|Closure $count): static
    {
        $this->limit = $count;

        return $this;
    }

    public function conversion(string|Closure|null $conversion): static
    {
        $this->conversion = $conversion;

        return $this;
    }

    /** The file's name next to a single thumbnail. */
    public function showName(bool|Closure $condition = true): static
    {
        $this->showName = $condition;

        return $this;
    }

    public function getSize(): int
    {
        return (int) $this->evaluate($this->size);
    }

    public function isCircular(): bool
    {
        return (bool) $this->evaluate($this->circular);
    }

    public function isStacked(): bool
    {
        return (bool) $this->evaluate($this->stacked);
    }

    public function getLimit(): int
    {
        return max(1, (int) $this->evaluate($this->limit));
    }

    public function shouldShowName(): bool
    {
        return (bool) $this->evaluate($this->showName);
    }

    /** @return list<array<string, mixed>> */
    public function getItems(): array
    {
        return self::itemsFrom($this->getState(), $this->evaluate($this->conversion));
    }

    /**
     * Ids, lists of ids, records or collections of records → previews, in order.
     *
     * @return list<array<string, mixed>>
     */
    public static function itemsFrom(mixed $state, ?string $conversion = 'thumb'): array
    {
        if ($state instanceof Model) {
            $state = [$state];
        } elseif ($state instanceof Collection) {
            $state = $state->all();
        } elseif (is_string($state) && str_starts_with(trim($state), '[')) {
            $state = json_decode($state, true) ?: [];
        }

        $state = is_array($state) ? $state : (filled($state) ? [$state] : []);
        $ids = [];
        $models = [];

        foreach ($state as $entry) {
            if ($entry instanceof Model) {
                $models[(int) $entry->getKey()] = $entry;
                $ids[] = (int) $entry->getKey();
            } elseif (is_scalar($entry) && Sources::decode($entry)[1] !== null) {
                $ids[] = is_numeric($entry) ? (int) $entry : (string) $entry;
            }
        }

        $models += MediaLibrary::resolveMany(array_values(array_diff($ids, array_keys($models))));

        $out = [];

        foreach ($ids as $id) {
            if (! isset($models[$id])) {
                continue;
            }

            $preview = MediaManager::preview($models[$id]);

            if ($conversion !== null && $conversion !== 'thumb') {
                $preview['thumb'] = MediaLibrary::conversionUrl($models[$id], $conversion) ?? $preview['thumb'];
            } elseif ($conversion === null) {
                $preview['thumb'] = $preview['is_image'] ? $preview['url'] : $preview['thumb'];
            }

            $out[] = $preview;
        }

        return $out;
    }
}
