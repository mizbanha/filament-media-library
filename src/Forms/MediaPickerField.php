<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Forms;

use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\AutoFolders;
use Mizbanha\FilamentMediaLibrary\Support\Sources;

/**
 * A form field backed by the media library.
 *
 * By default it stores what a Select would — a media id, or a list of ids
 * when `multiple()` — so it drops into an existing column. With collection()
 * it reads and writes a HasMediaLibrary collection on the record instead.
 *
 *   MediaPickerField::make('image_id')
 *   MediaPickerField::make('gallery')->collection('gallery')->multiple()->maxItems(12)
 *   MediaPickerField::make('brochure_id')->acceptedTypes(['application/pdf'])->folder('Brochures')
 */
class MediaPickerField extends Field
{
    protected string $view = 'media-library::field';

    protected bool|Closure $isMultiple = false;

    protected int|Closure|null $minItems = null;

    protected int|Closure|null $maxItems = null;

    /** @var list<string>|Closure|null */
    protected array|Closure|null $acceptedTypes = null;

    protected int|string|Closure|null $folder = null;

    protected bool|Closure $lockFolder = false;

    /** The library source this field picks from (`media-library.sources`); null: the default. */
    protected string|Closure|null $source = null;

    /** null: `auto_folders.mode`; false: off for this field; 'model' | 'record' | 'collection'. */
    protected string|bool|Closure|null $autoFolder = null;

    protected bool|Closure $requireAlt = false;

    /** @var list<string>|Closure|null */
    protected array|Closure|null $tags = null;

    protected string|Closure|null $previewConversion = 'thumb';

    protected bool|Closure $reorderable = true;

    protected ?string $collection = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Normalise whatever was stored (an int, a numeric string from a
        // settings row, an array) to what the field works with.
        $this->afterStateHydrated(function (MediaPickerField $component, mixed $state): void {
            $component->state($component->normalise($state));
        });

        $this->dehydrateStateUsing(fn (mixed $state): mixed => $this->normalise($state));

        // Files uploaded on a create page sit in the model's auto folder until the record exists.
        $this->saveRelationshipsUsing(function (MediaPickerField $component, ?Model $record, mixed $state): void {
            if ($record !== null && ($mode = $component->getAutoFolderMode()) !== null) {
                $ids = array_values(array_filter(array_map('intval', is_array($state) ? $state : [$state])));
                app(AutoFolders::class)->adopt($record, $ids, $component->getName(), $mode);
            }
        });

        // Every chosen id must still be a library item of an allowed type, and
        // the count within bounds — checked again on save, whatever the browser sent.
        $this->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            $ids = array_values(array_unique(array_filter(is_array($value) ? $value : [$value], fn ($v): bool => is_scalar($v) && Sources::decode($v)[1] !== null)));

            if ($ids === []) {
                return;
            }

            $records = collect(MediaLibrary::resolveMany($ids));

            if ($records->count() !== count($ids) || $this->takesUnseen($records->all())) {
                $fail(trans('media-library::media-library.errors.missing'));

                return;
            }

            if (($max = $this->getMaxItems()) !== null && count($ids) > $max) {
                $fail(trans('media-library::media-library.errors.too_many', ['max' => $max]));
            }

            if (($min = $this->getMinItems()) !== null && count($ids) < $min) {
                $fail(trans('media-library::media-library.errors.too_few', ['min' => $min]));
            }

            if (($types = $this->getAcceptedTypes()) !== null) {
                foreach ($records as $media) {
                    if (! MediaLibrary::accepts((string) $media->getAttribute('mime_type'), (string) $media->getAttribute('extension'), $types)) {
                        $fail(trans('media-library::media-library.invalid_type'));

                        return;
                    }
                }
            }
        });
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    public function minItems(int|Closure|null $count): static
    {
        $this->minItems = $count;

        // An empty value is never passed to the rule above, so "at least N" also means required.
        $this->required(fn (MediaPickerField $component): bool => ($component->getMinItems() ?? 0) > 0);

        return $this;
    }

    public function maxItems(int|Closure|null $count): static
    {
        $this->maxItems = $count;

        return $this;
    }

    public function getMinItems(): ?int
    {
        $value = $this->evaluate($this->minItems);

        return $value === null ? null : (int) $value;
    }

    public function getMaxItems(): ?int
    {
        $value = $this->evaluate($this->maxItems);

        if ($value === null && ! $this->isMultiple()) {
            return 1;
        }

        return $value === null ? null : (int) $value;
    }

    /** Only these types can be chosen or uploaded here: 'image/*', 'application/pdf', '.zip'. @param  list<string>|Closure|null  $types */
    public function acceptedTypes(array|Closure|null $types): static
    {
        $this->acceptedTypes = $types;

        return $this;
    }

    public function images(): static
    {
        return $this->acceptedTypes(['image/*']);
    }

    /** @return list<string>|null */
    public function getAcceptedTypes(): ?array
    {
        $types = $this->evaluate($this->acceptedTypes);

        return is_array($types) && $types !== [] ? array_values($types) : null;
    }

    /** Open in this folder (id or name, created when missing); lock() keeps the picker inside it. */
    public function folder(int|string|Closure|null $folder, bool|Closure $lock = false): static
    {
        $this->folder = $folder;
        $this->lockFolder = $lock;

        return $this;
    }

    public function getFolderId(): ?int
    {
        $folder = $this->evaluate($this->folder);

        if ($folder === null || ! MediaLibrary::foldersEnabled()) {
            return null;
        }

        if (is_int($folder) || ctype_digit((string) $folder)) {
            return (int) $folder;
        }

        return (int) (MediaFolder::query()->whereNull('parent_id')->where('name', (string) $folder)->value('id')
            ?? MediaFolder::query()->create(['name' => (string) $folder, 'parent_id' => null])->getKey());
    }

    /** Pick from another library source; the field stores "source:id". */
    public function source(string|Closure|null $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getSource(): ?string
    {
        $source = $this->evaluate($this->source);

        return is_string($source) && $source !== 'default' && Sources::exists($source) ? $source : null;
    }

    /**
     * Upload into a folder made for this model / record / collection (see
     * Support\AutoFolders). true: the configured mode, or 'record' when it is off.
     */
    public function autoFolder(string|bool|Closure $mode = true): static
    {
        $this->autoFolder = $mode;

        return $this;
    }

    public function getAutoFolderMode(): ?string
    {
        $mode = $this->evaluate($this->autoFolder);

        if ($mode === false) {
            return null;
        }

        return AutoFolders::mode($mode === true ? (config('media-library.auto_folders.mode') ?: 'record') : $mode);
    }

    /** Alt text must be filled before a file can be chosen here. */
    public function requireAlt(bool|Closure $condition = true): static
    {
        $this->requireAlt = $condition;

        return $this;
    }

    /** Open filtered to these tags (names). @param  list<string>|Closure|null  $tags */
    public function tags(array|Closure|null $tags): static
    {
        $this->tags = $tags;

        return $this;
    }

    /** Which conversion the field previews with ('thumb' by default, null for the original). */
    public function previewConversion(string|Closure|null $conversion): static
    {
        $this->previewConversion = $conversion;

        return $this;
    }

    public function reorderable(bool|Closure $condition = true): static
    {
        $this->reorderable = $condition;

        return $this;
    }

    public function isReorderable(): bool
    {
        return (bool) $this->evaluate($this->reorderable);
    }

    /**
     * Read and save a HasMediaLibrary collection instead of a column. The
     * collection's own rules (single, accepts, max) apply here too.
     */
    public function collection(string $name): static
    {
        $this->collection = $name;
        $this->dehydrated(false);

        $this->loadStateFromRelationshipsUsing(function (MediaPickerField $component, ?Model $record) use ($name): void {
            if ($record === null || ! in_array(HasMediaLibrary::class, class_uses_recursive($record), true)) {
                return;
            }

            $ids = $record->getMediaValues($name);
            $component->state($component->isMultiple() ? $ids : ($ids[0] ?? null));
        });

        $this->saveRelationshipsUsing(function (MediaPickerField $component, ?Model $record, mixed $state) use ($name): void {
            if ($record === null || ! in_array(HasMediaLibrary::class, class_uses_recursive($record), true)) {
                return;
            }

            $ids = array_values(array_filter(is_array($state) ? $state : [$state], fn ($v): bool => filled($v)));
            $record->syncMedia($ids, $name);
            app(AutoFolders::class)->adopt($record, array_values(array_filter($ids, 'is_int')), $name, $component->getAutoFolderMode() ?? false);
        });

        return $this;
    }

    /**
     * Whether a newly chosen file is one the person may not see. A file already saved on the record stays.
     *
     * @param  array<int, Model>  $records
     */
    protected function takesUnseen(array $records): bool
    {
        $saved = array_map('strval', $this->savedIds());

        return collect($records)->contains(fn (Model $m): bool => ! MediaLibrary::canView($m)
            && ! in_array((string) Sources::encode(Sources::of($m), (int) $m->getKey()), $saved, true));
    }

    /** @return list<int|string> what the record has stored now (the column or the collection) */
    private function savedIds(): array
    {
        $record = $this->getRecord();

        if (! $record instanceof Model || ! $record->exists) {
            return [];
        }

        $saved = $this->collection !== null
            ? (in_array(HasMediaLibrary::class, class_uses_recursive($record), true) ? $record->getMediaValues($this->collection) : [])
            : $record->getRawOriginal($this->getName());

        return array_values(array_filter((array) $this->normalise($saved), 'filled'));
    }

    /** @return array<string, mixed> what the library enforces while picking */
    public function getConstraints(): array
    {
        return Sources::using($this->getSource(), fn (): array => ['source' => $this->getSource()] + $this->constraintsOfSource());
    }

    /** @return array<string, mixed> */
    private function constraintsOfSource(): array
    {
        $tags = $this->evaluate($this->tags);

        return [
            'accept' => $this->getAcceptedTypes(),
            'min' => $this->getMinItems(),
            'max' => $this->isMultiple() ? $this->getMaxItems() : null,
            'folder' => $folder = $this->getFolderId(),
            'auto' => $folder === null && ($mode = $this->getAutoFolderMode()) !== null && ($model = $this->getModel()) !== null
                ? AutoFolders::token($model, $this->getRecord(), $this->collection ?? $this->getName(), $mode)
                : null,
            'lock_folder' => (bool) $this->evaluate($this->lockFolder),
            'require_alt' => (bool) $this->evaluate($this->requireAlt),
            'tags' => is_array($tags) && $tags !== [] && MediaLibrary::tagsEnabled()
                ? MediaLibrary::tags()->idsForNames(array_map('strval', array_values($tags)))
                : [],
        ];
    }

    /**
     * Previews for the current state, in the stored order.
     *
     * @return list<array<string, mixed>>
     */
    public function getPreviewItems(): array
    {
        $state = $this->getState();
        $records = MediaLibrary::resolveMany(is_array($state) ? $state : [$state]);
        $conversion = $this->evaluate($this->previewConversion);

        return array_values(collect($records)
            ->map(function (Model $media) use ($conversion): array {
                $preview = MediaManager::preview($media);

                if (! MediaLibrary::canView($media)) {
                    // Kept in the field, but its file is not handed to someone who may not see it.
                    return ['url' => null, 'thumb' => null] + $preview;
                }

                if ($conversion !== null && $conversion !== 'thumb') {
                    $preview['thumb'] = MediaLibrary::conversionUrl($media, (string) $conversion) ?? $preview['thumb'];
                }

                return $preview;
            })
            ->all());
    }

    /**
     * Ids of the default source stay integers; a file of another source is "source:id".
     *
     * @return int|string|list<int|string>|null
     */
    private function normalise(mixed $state): int|string|array|null
    {
        $one = function (mixed $value): int|string|null {
            [$source, $id] = Sources::decode($value);

            return $id === null || $id < 1 ? null : Sources::encode($source, $id);
        };

        if ($this->isMultiple()) {
            $list = is_array($state) ? $state : (filled($state) ? [$state] : []);

            return array_values(array_unique(array_filter(array_map($one, $list), fn ($v): bool => $v !== null)));
        }

        if (is_array($state)) {
            $state = reset($state);
        }

        return $one($state);
    }
}
