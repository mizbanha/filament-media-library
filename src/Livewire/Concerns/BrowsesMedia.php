<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\Captions;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;

/**
 * What is listed: the open folder (or everything, when searching), narrowed
 * by filters, the field's own limits and folder access, in the chosen order.
 */
trait BrowsesMedia
{
    public string $search = '';

    public string $sort = 'newest';

    public string $view = 'grid';

    public bool $trash = false;

    /** @var array<string, mixed> */
    public array $filters = [];

    public const FILTER_DEFAULTS = [
        'kind' => null, 'tags' => [], 'from' => null, 'to' => null, 'size' => null, 'orientation' => null,
        'uploader' => null, 'missing_alt' => false, 'unused' => false, 'duplicates' => false, 'license' => null,
    ];

    public function updatedSearch(): void
    {
        $this->limit = $this->pageSize();
    }

    public function updatedSort(): void
    {
        $this->limit = $this->pageSize();
    }

    public function updatedFilters(): void
    {
        $this->limit = $this->pageSize();
    }

    public function setView(string $view): void
    {
        $this->view = $view === 'list' ? 'list' : 'grid';
    }

    public function resetFilters(): void
    {
        $this->filters = self::FILTER_DEFAULTS;
        $this->limit = $this->pageSize();
    }

    public function removeFilter(string $key, mixed $value = null): void
    {
        if ($key === 'tags' && $value !== null) {
            $this->filters['tags'] = array_values(array_diff((array) ($this->filters['tags'] ?? []), [(int) $value]));

            return;
        }

        $this->filters[$key] = self::FILTER_DEFAULTS[$key] ?? null;
    }

    public function toggleTrash(): void
    {
        $this->trash = ! $this->trash && MediaLibrary::trashEnabled();
        $this->selected = [];
        $this->detailId = null;
        $this->limit = $this->pageSize();
    }

    public function loadMore(): void
    {
        $this->limit += $this->pageSize();
    }

    public function activeFilterCount(): int
    {
        $count = 0;

        foreach (self::FILTER_DEFAULTS as $key => $default) {
            $value = $this->filters[$key] ?? $default;

            if ($value !== $default && $value !== '' && $value !== []) {
                $count++;
            }
        }

        return $count;
    }

    protected function pageSize(): int
    {
        return max(12, (int) config('media-library.per_page', 48));
    }

    /** @return Builder<Model> */
    protected function itemsQuery(): Builder
    {
        $query = MediaLibrary::query();
        $f = $this->filters + self::FILTER_DEFAULTS;

        if ($this->trash && MediaLibrary::trashEnabled()) {
            $query->onlyTrashed();
        }

        // A picker offers only files that may be used; managing shows
        // everything, inactive ones marked.
        if (! $this->manage) {
            $query->where('is_active', true);
        }

        $hidden = app(FolderAccess::class)->hiddenFolderIds();

        if ($hidden !== []) {
            $query->where(fn (Builder $q) => $q->whereNull('folder_id')->orWhereNotIn('folder_id', $hidden));
        }

        // The field's own limit on types.
        if (($this->constraints['accept'] ?? null) !== null) {
            $this->whereAccepts($query, (array) $this->constraints['accept']);
        }

        $term = trim($this->search);

        if ($term !== '') {
            // A search looks everywhere — nobody remembers which folder.
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(function (Builder $q) use ($like, $term): void {
                $q->where('original_filename', 'like', $like)
                    ->orWhere('filename', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('alt_text', 'like', $like)
                    ->orWhere('caption', 'like', $like);

                if (config('media-library.transcripts.searchable', true) && Captions::transcriptsEnabled()) {
                    $q->orWhere('transcript', 'like', $like);
                }

                if (MediaLibrary::tagsEnabled() && ($tagIds = MediaLibrary::tags()->idsMatching($term)) !== []) {
                    $q->orWhereIn('id', MediaLibrary::tags()->mediaIds($tagIds));
                }
            });
        } elseif (MediaLibrary::foldersEnabled() && ! $this->trash) {
            $query->where('folder_id', $this->folderId);
        }

        if ($f['kind']) {
            $this->whereKind($query, (string) $f['kind']);
        }

        if ($f['tags'] !== [] && MediaLibrary::tagsEnabled()) {
            $query->whereIn('id', MediaLibrary::tags()->mediaIds(array_map('intval', (array) $f['tags'])));
        }

        if ($f['from']) {
            $query->whereDate('created_at', '>=', $f['from']);
        }

        if ($f['to']) {
            $query->whereDate('created_at', '<=', $f['to']);
        }

        match ($f['size']) {
            'small' => $query->where('size_bytes', '<', 500 * 1024),
            'medium' => $query->whereBetween('size_bytes', [500 * 1024, 5 * 1024 * 1024]),
            'large' => $query->where('size_bytes', '>', 5 * 1024 * 1024),
            default => null,
        };

        match ($f['orientation']) {
            'landscape' => $query->whereColumn('width', '>', 'height'),
            'portrait' => $query->whereColumn('width', '<', 'height'),
            'square' => $query->whereColumn('width', '=', 'height')->whereNotNull('width'),
            default => null,
        };

        if ($f['uploader']) {
            $query->where('created_by', (int) $f['uploader']);
        }

        if ($f['missing_alt']) {
            $locale = app()->getLocale();
            $query->where('mime_type', 'like', 'image/%')->where(function (Builder $q) use ($locale): void {
                $q->whereNull('alt_text')->orWhere('alt_text', '')->orWhere('alt_text', '{}')->orWhere('alt_text', '[]');

                if (MediaLibrary::isTranslatable(new (MediaLibrary::model()), 'alt_text')) {
                    // JSON without this language; a plain string (stored before translations) counts as filled.
                    $q->orWhere(fn (Builder $j) => $j->where('alt_text', 'like', '{%')->where('alt_text', 'not like', '%"'.$locale.'":"_%')->where('alt_text', 'not like', '%"'.$locale.'": "_%'));
                }
            });
        }

        if ($f['unused']) {
            foreach (MediaUsage::referencingColumns() as $ref) {
                $query->whereNotIn('id', DB::table($ref['table'])->whereNotNull($ref['column'])->select($ref['column']));
            }
        }

        if ($f['duplicates'] && MediaLibrary::hasColumn('checksum')) {
            $query->whereIn('checksum', MediaLibrary::query()->select('checksum')->whereNotNull('checksum')->groupBy('checksum')->havingRaw('count(*) > 1'));
        }

        if ($f['license'] && MediaLibrary::licenseEnabled()) {
            $f['license'] === 'expired'
                ? $query->whereDate('license_expires_at', '<', now()->toDateString())
                : $query->whereBetween('license_expires_at', [now()->toDateString(), now()->addDays((int) config('media-library.license.warn_days', 14))->toDateString()]);
        }

        return match ($this->sort) {
            'oldest' => $query->orderBy('id'),
            'name' => $query->orderBy('original_filename')->orderBy('id'),
            'largest' => $query->orderByDesc('size_bytes')->orderByDesc('id'),
            'smallest' => $query->orderBy('size_bytes')->orderBy('id'),
            'updated' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $types
     */
    protected function whereAccepts(Builder $query, array $types): void
    {
        $types = MediaLibrary::acceptedTypes($types);

        if ($types === ['*']) {
            return;
        }

        $query->where(function (Builder $q) use ($types): void {
            foreach ($types as $type) {
                match (true) {
                    str_starts_with($type, '.') => $q->orWhere('extension', substr($type, 1)),
                    str_ends_with($type, '/*') => $q->orWhere('mime_type', 'like', substr($type, 0, -1).'%'),
                    default => $q->orWhere('mime_type', $type),
                };
            }
        });
    }

    /** @param  Builder<Model>  $query */
    protected function whereKind(Builder $query, string $kind): void
    {
        match ($kind) {
            'image' => $query->where('mime_type', 'like', 'image/%'),
            'video' => $query->where('mime_type', 'like', 'video/%'),
            'audio' => $query->where('mime_type', 'like', 'audio/%'),
            'pdf' => $query->where('mime_type', 'application/pdf'),
            'document' => $query->where(fn (Builder $q) => $q->where('mime_type', 'like', '%word%')->orWhere('mime_type', 'like', '%presentation%')->orWhere('mime_type', 'like', '%opendocument%')->orWhere('mime_type', 'like', '%spreadsheet%')->orWhere('mime_type', 'like', '%excel%')->orWhere('mime_type', 'like', 'text/%')),
            'archive' => $query->where(fn (Builder $q) => $q->where('mime_type', 'like', '%zip%')->orWhere('mime_type', 'like', '%rar%')->orWhere('mime_type', 'like', '%7z%')->orWhere('mime_type', 'like', '%tar%')->orWhere('mime_type', 'like', '%gzip%')),
            default => null,
        };
    }

    /** @return BaseCollection<int, Model> */
    #[Computed]
    public function items(): BaseCollection
    {
        $items = $this->itemsQuery()->limit($this->limit + 1)->get();

        // Folder names for search results, in one query.
        $folderIds = $items->pluck('folder_id')->filter()->unique()->all();
        $names = $folderIds === [] ? [] : MediaFolder::query()->whereKey($folderIds)->pluck('name', 'id')->all();
        $items->each(fn (Model $media) => $media->setAttribute('library_folder_name', $names[$media->getAttribute('folder_id')] ?? null));

        return $items;
    }

    #[Computed]
    public function totalInView(): int
    {
        return $this->itemsQuery()->count();
    }

    #[Computed]
    public function trashCount(): int
    {
        return MediaLibrary::trashEnabled() ? MediaLibrary::query()->onlyTrashed()->count() : 0;
    }

    /** @return list<array{id: int, label: string, color: string|null}> */
    #[Computed]
    public function allTags(): array
    {
        if (! MediaLibrary::tagsEnabled()) {
            return [];
        }

        return MediaLibrary::tags()->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function uploaders(): array
    {
        $ids = MediaLibrary::query()->whereNotNull('created_by')->distinct()->limit(200)->pluck('created_by')->all();

        if ($ids === []) {
            return [];
        }

        try {
            return MediaLibrary::userModel()::query()->whereKey($ids)->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
