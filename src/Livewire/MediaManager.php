<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire;

use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\BrowsesMedia;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\DeletesMedia;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\EditsImages;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\ManagesDetails;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\ManagesFolders;
use Mizbanha\FilamentMediaLibrary\Livewire\Concerns\ReceivesUploads;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\AutoFolders;
use Mizbanha\FilamentMediaLibrary\Support\Captions;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskIndex;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskSource;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;
use Mizbanha\FilamentMediaLibrary\Support\ImageProcessor;
use Mizbanha\FilamentMediaLibrary\Support\S3Multipart;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The media library. One component, three ways in:
 *
 * - PICK: opened by a MediaPickerField (browser event `cf-media-open`); answers
 *   with the chosen files (`cf-media-picked`) and never touches the form.
 * - ATTACH: opened by the "add from library" table button; the chosen files
 *   become rows of that table's relationship.
 * - BROWSE: opened from the toolbar (or rendered inline by a page) to
 *   organise, upload, edit and clean up files.
 *
 * The work is split by subject into the Concerns traits. Every write goes
 * through the media model's policy and, for folders, FolderAccess.
 */
class MediaManager extends Component
{
    use BrowsesMedia;
    use DeletesMedia;
    use EditsImages;
    use ManagesDetails;
    use ManagesFolders;
    use ReceivesUploads;
    use WithFileUploads;

    /** Rendered inline in a page rather than as a modal. */
    public bool $inline = false;

    /** Browse/manage mode: bulk actions, details on click, no "choose" footer. */
    public bool $manage = false;

    public bool $open = false;

    public bool $multiple = false;

    /** Who asked: a field id, or an encrypted "attach:" target. Echoed back. */
    public ?string $target = null;

    /** @var list<int> */
    public array $selected = [];

    public int $limit = 48;

    /**
     * What the field that opened the library allows: accept (types), min, max,
     * folder (+ lock_folder), require_alt, tags. Set by openPicker only.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $constraints = [];

    /** The library source shown (null: the default). Changed only through switchSource / openPicker. */
    #[Locked]
    public ?string $source = null;

    public function mount(bool $inline = false, ?string $source = null): void
    {
        if ($source !== null && $source !== 'default' && Sources::allows($source)) {
            $this->source = $source;
            Sources::activate($source);
        }

        $this->inline = $inline;
        $this->manage = $inline;
        $this->open = $inline;
        $this->limit = $this->pageSize();
        $this->filters = self::FILTER_DEFAULTS;
        $this->view = in_array(config('media-library.default_view'), ['grid', 'list'], true) ? (string) config('media-library.default_view') : 'grid';
    }

    /** Every request works on this component's source; the page around it gets the default back. */
    public function hydrate(): void
    {
        Sources::activate($this->source !== null && Sources::allows($this->source) ? $this->source : null);
    }

    public function dehydrate(): void
    {
        Sources::activate(null);
    }

    public function switchSource(string $name): void
    {
        abort_unless(Sources::allows($name), 403);

        $this->source = $name === 'default' ? null : $name;
        Sources::activate($this->source);
        $this->reset('search', 'detailId', 'trash', 'lockedFolder', 'folderId', 'selected');
        $this->filters = self::FILTER_DEFAULTS;
        $this->limit = $this->pageSize();
    }

    // ------------------------------------------------------------------
    // Opening and answering
    // ------------------------------------------------------------------

    /**
     * @param  list<int|string>  $selected
     * @param  array<string, mixed>  $constraints
     */
    public function openPicker(string $target, bool $multiple = false, array $selected = [], array $constraints = []): void
    {
        if ($this->inline) {
            return;
        }

        Gate::authorize('viewAny', MediaLibrary::model());

        // A field may ask for another source; the folder and the current choice are looked up there.
        $source = is_string($constraints['source'] ?? null) && $constraints['source'] !== 'default' ? $constraints['source'] : null;
        abort_unless(Sources::allows($source), 403);
        $this->source = $source;
        Sources::activate($source);

        $this->reset('search', 'detailId', 'trash', 'lockedFolder');
        $this->filters = self::FILTER_DEFAULTS;
        $this->limit = $this->pageSize();
        $this->manage = false;
        $this->target = $target;
        $this->multiple = $multiple;
        $this->constraints = $this->cleanConstraints($constraints);
        $this->selected = array_values(array_unique(array_filter(array_map(
            fn ($value): ?int => ($decoded = Sources::decode($value))[0] === $source ? $decoded[1] : null,
            $selected,
        ))));
        $this->open = true;

        if (($this->constraints['tags'] ?? []) !== []) {
            $this->filters['tags'] = $this->constraints['tags'];
        }

        // Start where the current choice lives, so "change" opens next to it —
        // or in the field's own folder.
        $first = $this->selected[0] ?? null;

        if (($this->constraints['folder'] ?? null) !== null) {
            $this->folderId = (int) $this->constraints['folder'];
        } elseif ($first !== null) {
            $folder = MediaLibrary::query()->whereKey($first)->value('folder_id');
            $this->folderId = $folder === null ? null : (int) $folder;
        }

        if ($this->folderId !== null && ! app(FolderAccess::class)->canView($this->folderId)) {
            $this->folderId = null;
        }
    }

    public function openBrowser(): void
    {
        if ($this->inline) {
            return;
        }

        Gate::authorize('viewAny', MediaLibrary::model());

        $this->reset('search', 'detailId', 'target', 'selected', 'constraints', 'trash', 'lockedFolder');
        $this->filters = self::FILTER_DEFAULTS;
        $this->limit = $this->pageSize();
        $this->manage = true;
        $this->multiple = true;
        $this->open = true;
    }

    public function close(): void
    {
        if ($this->inline) {
            return;
        }

        $this->open = false;
        $this->detailId = null;
    }

    /**
     * Escape peels one layer: the details panel first, then the modal. Decided
     * here, where the state is authoritative.
     */
    public function escape(): void
    {
        if ($this->detailId !== null) {
            $this->detailId = null;

            return;
        }

        $this->close();
    }

    /** Hand the choice back to whoever asked — once it meets the field's rules. */
    public function confirm(): void
    {
        if ($this->target !== null && str_starts_with($this->target, 'attach:')) {
            $this->attach(substr($this->target, 7));

            return;
        }

        $items = $this->previewsFor($this->selected);
        $min = (int) ($this->constraints['min'] ?? 0);

        if ($min > 0 && count($items) < $min) {
            $this->toastError(trans('media-library::media-library.errors.too_few', ['min' => $min]));

            return;
        }

        if (($this->constraints['require_alt'] ?? false) || MediaLibrary::requireAlt()) {
            $missing = MediaLibrary::query()->whereKey($this->selected)->get()
                ->filter(fn (Model $m): bool => MediaLibrary::isImage($m) && trim(MediaLibrary::altText($m, app()->getLocale()) ?: (string) $m->getAttribute('alt_text')) === '');

            if ($missing->isNotEmpty()) {
                $this->toastError(trans('media-library::media-library.errors.alt_required', ['files' => $missing->map(fn (Model $m): string => MediaLibrary::label($m))->implode('، ')]));
                $this->showDetails((int) $missing->first()->getKey());

                return;
            }
        }

        $this->dispatch('cf-media-picked', target: $this->target, ids: array_column($items, 'id'), items: $items);
        $this->close();
    }

    public function toggle(int $id): void
    {
        if (! $this->multiple && ! $this->manage) {
            $this->selected = $this->selected === [$id] ? [] : [$id];

            return;
        }

        if (in_array($id, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$id]));

            return;
        }

        $max = (int) ($this->constraints['max'] ?? 0);

        if (! $this->manage && $max > 0 && count($this->selected) >= $max) {
            $this->toastError(trans('media-library::media-library.errors.too_many', ['max' => $max]));

            return;
        }

        $this->selected = [...$this->selected, $id];
    }

    /** Double-click: choose and close in one go (single pick). */
    public function pick(int $id): void
    {
        if ($this->manage) {
            $this->showDetails($id);

            return;
        }

        if ($this->multiple) {
            $this->toggle($id);

            return;
        }

        $this->selected = [$id];
        $this->confirm();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** Select every file in the current view (up to what is loaded). */
    public function selectAll(): void
    {
        $this->selected = $this->items->take($this->limit)->map(fn (Model $m): int => (int) $m->getKey())->values()->all();
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function selectedPreviews(): array
    {
        return $this->previewsFor($this->selected);
    }

    /**
     * One row per chosen file on the relationship of a configured relation
     * manager; files already attached are skipped.
     */
    private function attach(string $payload): void
    {
        try {
            [$managerClass, $ownerClass, $ownerKey] = decrypt($payload);
        } catch (DecryptException) {
            abort(403);
        }

        $config = (array) (config('media-library.attach')[$managerClass] ?? []);

        if ($config === [] || ! is_subclass_of($managerClass, RelationManager::class)) {
            abort(403);
        }

        /** @var Model $owner */
        $owner = $ownerClass::query()->findOrFail($ownerKey);
        Gate::authorize('update', $owner);

        $relation = $owner->{$managerClass::getRelationshipName()}();
        $foreignKey = (string) ($config['foreign_key'] ?? 'media_id');
        $primary = $config['primary_column'] ?? null;
        $defaults = (array) ($config['defaults'] ?? []);

        $existing = $relation->pluck($foreignKey)->map(fn ($id): int => (int) $id)->all();
        $hasPrimary = $primary !== null && (clone $relation)->where($primary, true)->exists();
        $nextSort = (int) $relation->max('sort_order') + 1;
        $added = 0;

        foreach ($this->selected as $mediaId) {
            if (in_array($mediaId, $existing, true)) {
                continue;
            }

            $relation->create([
                ...$defaults,
                $foreignKey => $mediaId,
                'sort_order' => $nextSort + $added,
                ...($primary !== null ? [$primary => ! $hasPrimary && $added === 0] : []),
            ]);

            $existing[] = $mediaId;
            $added++;
        }

        $this->toastSuccess(trans_choice('media-library::media-library.flash.attached', $added, ['count' => $added]));
        $this->dispatch('cf-media-attached', target: $this->target);
        $this->close();
    }

    // ------------------------------------------------------------------
    // Custom actions (MediaLibraryPlugin::actions)
    // ------------------------------------------------------------------

    /** @param  list<int>|null  $ids */
    public function runAction(string $name, ?array $ids = null): void
    {
        $action = MediaLibraryPlugin::registeredActions()[$name] ?? null;
        abort_if($action === null || ! $action->isVisible(), 404);

        $media = MediaLibrary::query()->whereKey($ids ?? $this->selected)->get();

        foreach ($media as $record) {
            Gate::authorize($action->ability(), $record);
        }

        try {
            $message = $action->run($media);
        } catch (Throwable $e) {
            report($e);
            $this->toastError($e->getMessage() ?: trans('media-library::media-library.errors.action_failed'));

            return;
        }

        $this->toastSuccess($message ?? trans('media-library::media-library.flash.action_done'));
    }

    // ------------------------------------------------------------------
    // Downloading
    // ------------------------------------------------------------------

    public function download(int $id): StreamedResponse
    {
        $media = MediaLibrary::queryWithTrashed()->findOrFail($id);
        abort_unless(MediaLibrary::canView($media), 403);

        $base = pathinfo((string) ($media->getAttribute('original_filename') ?: $media->getAttribute('filename')), PATHINFO_FILENAME);
        $name = Str::slug($base, '-', null) ?: 'media-'.$media->getKey();

        return Storage::disk((string) $media->getAttribute('disk'))
            ->download(MediaLibrary::path($media), $name.'.'.$media->getAttribute('extension'));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * What a field needs to draw a chosen file without another request.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    protected function previewsFor(array $ids): array
    {
        $records = MediaLibrary::query()->whereKey($ids)->get()
            ->filter(fn (Model $m): bool => MediaLibrary::canView($m))
            ->keyBy(fn (Model $m): int => (int) $m->getKey());

        return array_values(collect($ids)
            ->map(fn (int $id): ?Model => $records->get($id))
            ->filter()
            ->map(fn (Model $media): array => self::preview($media))
            ->all());
    }

    /** @return array<string, mixed> */
    public static function preview(Model $media): array
    {
        $kind = MediaLibrary::kind($media);

        return [
            'id' => Sources::encode(Sources::of($media), (int) $media->getKey()),
            'url' => MediaLibrary::url($media),
            'thumb' => MediaLibrary::thumbnailUrl($media),
            'name' => MediaLibrary::label($media),
            'alt' => (string) $media->getAttribute('alt_text'),
            'width' => $media->getAttribute('width'),
            'height' => $media->getAttribute('height'),
            'is_image' => MediaLibrary::isImage($media),
            'kind' => $kind,
            'icon' => MediaLibrary::kindIcon($kind),
            'ext' => strtoupper((string) $media->getAttribute('extension')),
            'size' => self::humanSize((int) $media->getAttribute('size_bytes')),
        ];
    }

    public static function humanSize(?int $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float) $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $size : number_format($size, 1)).' '.$units[$unit];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private function cleanConstraints(array $given): array
    {
        $accept = $given['accept'] ?? null;

        return [
            'accept' => is_array($accept) && $accept !== [] ? array_values(array_map('strval', $accept)) : null,
            'min' => max(0, (int) ($given['min'] ?? 0)),
            'max' => max(0, (int) ($given['max'] ?? 0)),
            'folder' => isset($given['folder']) && is_numeric($given['folder']) && MediaFolder::query()->whereKey((int) $given['folder'])->exists()
                ? (int) $given['folder']
                // The field's auto folder, made now that someone is about to pick or upload for it.
                : (is_string($given['auto'] ?? null) && AutoFolders::enabled() ? app(AutoFolders::class)->resolve($given['auto']) : null),
            'lock_folder' => (bool) ($given['lock_folder'] ?? false),
            'require_alt' => (bool) ($given['require_alt'] ?? false),
            'tags' => array_values(array_map('intval', array_filter((array) ($given['tags'] ?? []), 'is_numeric'))),
        ];
    }

    protected function userId(): ?int
    {
        return auth()->id() === null ? null : (int) auth()->id();
    }

    protected function toastSuccess(string $message): void
    {
        $this->dispatch('cf-media-toast', type: 'success', message: $message, source: $this->getId());
    }

    protected function toastError(string $message): void
    {
        $this->dispatch('cf-media-toast', type: 'error', message: $message, source: $this->getId());
    }

    public function render(): View
    {
        // A disk source: what is on the disk now, in the folder that is open.
        if (DiskSource::active() && ! $this->trash) {
            app(DiskIndex::class)->sync($this->folderId);
        }

        $processor = app(ImageProcessor::class);
        $accept = $this->constraints['accept'] ?? null;
        $access = app(FolderAccess::class);

        return view('media-library::manager', [
            // The source switcher, when there is more than one this person may open (never while picking for a field).
            'sources' => $this->target === null ? array_map(fn (string $name): array => ['name' => $name, 'label' => Sources::label($name)], Sources::available()) : [],
            'currentSource' => $this->source ?? 'default',
            'locales' => MediaLibrary::locales(),
            'canCreate' => Gate::allows('create', MediaLibrary::model()) && $access->canUpload($this->folderId),
            'canDelete' => Gate::allows('deleteAny', MediaLibrary::model()),
            'canManageFolder' => $this->folderId === null || $access->canManage($this->folderId),
            // The field's own limit when it has one (the server checks both).
            'accept' => MediaLibrary::acceptAttribute($accept),
            'acceptLabel' => MediaLibrary::acceptedLabel($accept),
            'maxKb' => MediaLibrary::maxSizeKb(),
            'foldersEnabled' => MediaLibrary::foldersEnabled(),
            'folderAccess' => FolderAccess::enabled(),
            'tagsEnabled' => MediaLibrary::tagsEnabled(),
            'trashEnabled' => MediaLibrary::trashEnabled(),
            'versionsEnabled' => MediaLibrary::versionsEnabled(),
            'focalEnabled' => MediaLibrary::focalPointEnabled(),
            'licenseEnabled' => MediaLibrary::licenseEnabled(),
            'auditEnabled' => MediaLibrary::auditEnabled() && config('media-library.audit.driver') !== 'activitylog',
            'hasDescription' => MediaLibrary::hasColumn('description'),
            'hasTranscript' => Captions::transcriptsEnabled(),
            'captionsEnabled' => Captions::enabled(),
            'hasVisibility' => MediaLibrary::hasColumn('visibility'),
            'actions' => array_values(array_map(fn ($a): array => $a->toArray(), array_filter(MediaLibraryPlugin::registeredActions(), fn ($a): bool => $a->isVisible()))),
            'uploadSettings' => [
                // Changeable per batch only where config allows it.
                'canOverride' => $processor->enabled() && (bool) config('media-library.processing.allow_override', true),
                'canWatermark' => $processor->enabled() && (bool) config('media-library.watermark.allow_override', true) && $processor->hasWatermark(),
                'formats' => $processor->availableFormats(),
                'defaults' => $processor->options(),
            ],
            'uploader' => [
                'chunkSize' => max(1, (int) config('media-library.uploads.chunk_size_mb', 5)) * 1024 * 1024,
                'parallel' => max(1, min(6, (int) config('media-library.uploads.parallel', 2))),
                's3' => S3Multipart::available(),
                'fromUrl' => (bool) config('media-library.uploads.from_url', true),
                'start' => route('media-library.uploads.start'),
                'append' => route('media-library.uploads.append', ['upload' => '__ID__']),
            ],
            'editorConfig' => [
                'ratios' => array_values(array_filter(
                    (array) config('media-library.editor.aspect_ratios', []),
                    fn ($ratio): bool => is_string($ratio) && preg_match('/^\d+(\.\d+)?:\d+(\.\d+)?$/', $ratio) === 1,
                )),
                'curations' => collect((array) config('media-library.editor.curations', []))
                    ->map(fn ($c, $name): array => ['name' => (string) $name, 'label' => (string) ($c['label'] ?? $name), 'width' => (int) ($c['width'] ?? 0), 'height' => (int) ($c['height'] ?? 0)])
                    ->values()->all(),
                'fonts' => array_values((array) config('media-library.editor.fonts', ['Tahoma'])),
                'watermarks' => $this->watermarkGallery($processor),
                'watermarkText' => (string) config('media-library.watermark.text', ''),
                'formats' => $processor->availableFormats(),
                'maxSide' => (int) config('media-library.processing.max_width', 2400) ?: 4000,
            ],
            'licenseTypes' => (array) config('media-library.license.types', []),
        ]);
    }

    /** @return list<array{label: string, url: string}> */
    private function watermarkGallery(ImageProcessor $processor): array
    {
        $out = [];
        $images = (array) config('media-library.watermark.gallery', []);

        if (($main = $processor->watermarkImage()) !== null) {
            $images = ['Logo' => $main] + $images;
        }

        foreach ($images as $label => $path) {
            $path = is_callable($path) ? $path() : $path;

            if (is_string($path) && is_file($path) && filesize($path) < 2 * 1024 * 1024) {
                $out[] = ['label' => (string) $label, 'url' => 'data:'.(mime_content_type($path) ?: 'image/png').';base64,'.base64_encode((string) file_get_contents($path))];
            }
        }

        return $out;
    }
}
