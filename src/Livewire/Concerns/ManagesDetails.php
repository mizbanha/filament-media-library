<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Mizbanha\FilamentMediaLibrary\Events\MediaUpdated;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaAudit;
use Mizbanha\FilamentMediaLibrary\Models\MediaVersion;
use Mizbanha\FilamentMediaLibrary\Support\Captions;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\Disk\DiskSource;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Mizbanha\FilamentMediaLibrary\Support\UploadRejected;
use Mizbanha\FilamentMediaLibrary\Support\Versions;
use Throwable;
use ZipArchive;

/** The details panel: everything about one file, editable in place. */
trait ManagesDetails
{
    /** Set only by showDetails(), which checks access: the client could otherwise point it at any file. */
    #[Locked]
    public ?int $detailId = null;

    /** @var array<string, mixed> */
    public array $edit = [];

    private const TEXT_FIELDS = ['title', 'alt_text', 'caption', 'description'];

    /** A subtitle file being added (Livewire upload). */
    public $captionUpload = null;

    public string $captionLang = '';

    public string $captionLabel = '';

    public function showDetails(int $id): void
    {
        $media = MediaLibrary::queryWithTrashed()->findOrFail($id);
        abort_unless(MediaLibrary::canView($media), 403);

        $this->detailId = $id;
        $this->edit = [
            'original_filename' => (string) $media->getAttribute('original_filename'),
            'is_active' => (bool) $media->getAttribute('is_active'),
            'tags' => MediaLibrary::tagsEnabled() ? $this->tagsOf($id) : [],
            'visibility' => MediaLibrary::hasColumn('visibility') ? (string) ($media->getAttribute('visibility') ?: 'public') : 'public',
            'credit' => MediaLibrary::hasColumn('credit') ? (string) $media->getAttribute('credit') : '',
            'license' => MediaLibrary::hasColumn('license') ? (string) $media->getAttribute('license') : '',
            'license_expires_at' => MediaLibrary::hasColumn('license_expires_at') ? optional($media->getAttribute('license_expires_at'))->format('Y-m-d') : null,
        ];

        foreach ($this->textFields($media) as $field) {
            foreach (array_keys(MediaLibrary::locales()) as $locale) {
                $this->edit[$field][$locale] = MediaLibrary::isTranslatable($media, $field)
                    ? (string) ($media->getTranslation($field, $locale, false) ?? '')
                    : (string) ($media->getAttribute($field) ?? '');
            }
        }
    }

    public function closeDetails(): void
    {
        $this->detailId = null;
    }

    #[Computed]
    public function detail(): ?Model
    {
        return $this->detailId === null ? null : MediaLibrary::queryWithTrashed()->find($this->detailId);
    }

    /** @return list<string> */
    #[Computed]
    public function detailUsage(): array
    {
        $detail = $this->detail();

        return $detail === null ? [] : MediaUsage::describe($detail);
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function detailVersions(): array
    {
        if ($this->detailId === null || ! MediaLibrary::versionsEnabled()) {
            return [];
        }

        return MediaVersion::query()->where('media_id', $this->detailId)->orderByDesc('version')->get()
            ->map(fn (MediaVersion $v): array => [
                'id' => (int) $v->id,
                'version' => $v->version,
                'reason' => (string) $v->getAttribute('reason'),
                'date' => MediaLibrary::formatDate($v->created_at),
                'size' => self::humanSize((int) $v->getAttribute('size_bytes')),
                'dims' => $v->getAttribute('width') ? $v->getAttribute('width').'×'.$v->getAttribute('height') : null,
                'url' => str_starts_with((string) $v->getAttribute('mime_type'), 'image/') ? $v->url() : null,
                'link' => $v->url(),
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function detailAudits(): array
    {
        if ($this->detailId === null || ! MediaLibrary::auditEnabled() || config('media-library.audit.driver') === 'activitylog'
            || ! MediaLibrary::schema()->hasTable(MediaLibrary::tableName('audits'))) {
            return [];
        }

        $rows = MediaAudit::query()->where('media_id', $this->detailId)->latest('id')->limit(50)->get();
        $names = $this->userNames($rows->pluck('user_id')->filter()->unique()->all());

        return $rows->map(fn (MediaAudit $a): array => [
            'event' => $a->event,
            'label' => trans()->has('media-library::media-library.audit.events.'.$a->event) ? trans('media-library::media-library.audit.events.'.$a->event) : $a->event,
            'user' => $names[$a->getAttribute('user_id')] ?? null,
            'date' => MediaLibrary::formatDate($a->created_at),
        ])->all();
    }

    /** What the preview can show without the browser opening the file: text lines or a zip's contents. @return array{type: string, lines: list<string>}|null */
    #[Computed]
    public function detailPeek(): ?array
    {
        $media = $this->detail();

        if ($media === null) {
            return null;
        }

        $kind = MediaLibrary::kind($media);
        $disk = Storage::disk((string) $media->getAttribute('disk'));

        try {
            if ($kind === 'text' || ($kind === 'spreadsheet' && $media->getAttribute('extension') === 'csv')) {
                $stream = $disk->readStream(MediaLibrary::path($media));
                $text = (string) fread($stream, 16384);
                fclose($stream);

                return ['type' => 'text', 'lines' => array_slice(preg_split('/\r?\n/', mb_convert_encoding($text, 'UTF-8', 'UTF-8')) ?: [], 0, 60)];
            }

            if ($kind === 'archive' && $media->getAttribute('extension') === 'zip' && class_exists(ZipArchive::class)) {
                $temp = tempnam(sys_get_temp_dir(), 'mlzip');
                file_put_contents((string) $temp, $disk->readStream(MediaLibrary::path($media)));
                $zip = new ZipArchive;
                $lines = [];

                if ($zip->open((string) $temp) === true) {
                    for ($i = 0; $i < min($zip->numFiles, 200); $i++) {
                        $stat = $zip->statIndex($i);
                        $lines[] = $stat['name'].'  ('.self::humanSize((int) $stat['size']).')';
                    }

                    if ($zip->numFiles > 200) {
                        $lines[] = '… +'.($zip->numFiles - 200);
                    }

                    $zip->close();
                }

                @unlink((string) $temp);

                return ['type' => 'zip', 'lines' => $lines];
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    public function saveDetails(): void
    {
        $media = MediaLibrary::query()->findOrFail($this->detailId);
        Gate::authorize('update', $media);

        $locales = array_keys(MediaLibrary::locales());
        $default = app()->getLocale();

        $rules = [
            'edit.original_filename' => ['required', 'string', 'max:191'],
            'edit.credit' => ['nullable', 'string', 'max:191'],
            'edit.license' => ['nullable', 'string', 'max:64'],
            'edit.license_expires_at' => ['nullable', 'date'],
            'edit.tags' => ['array', 'max:30'],
            'edit.tags.*' => ['string', 'max:60'],
            'edit.visibility' => ['in:public,private'],
        ];

        foreach ($this->textFields($media) as $field) {
            foreach ($locales as $locale) {
                $rules["edit.{$field}.{$locale}"] = ['nullable', 'string', match ($field) {
                    'transcript' => 'max:200000',
                    'description' => 'max:5000',
                    default => 'max:500',
                }];
            }
        }

        // Alt text required for images, in the app's language at least.
        if (MediaLibrary::requireAlt() && MediaLibrary::isImage($media)) {
            $rules['edit.alt_text.'.(in_array($default, $locales, true) ? $default : $locales[0])][] = 'required';
        }

        $this->validate($rules, [], [
            'edit.original_filename' => trans('media-library::media-library.fields.name'),
            'edit.alt_text.'.$default => trans('media-library::media-library.fields.alt_text'),
        ]);

        foreach ($this->textFields($media) as $field) {
            $values = array_filter(
                array_map(fn ($v): string => trim((string) $v), (array) ($this->edit[$field] ?? [])),
                fn (string $v): bool => $v !== '',
            );

            if (MediaLibrary::isTranslatable($media, $field)) {
                // Only the languages shown are touched; any others are kept.
                foreach ($locales as $locale) {
                    isset($values[$locale])
                        ? $media->setTranslation($field, $locale, $values[$locale])
                        : $media->forgetTranslation($field, $locale);
                }
            } else {
                $media->setAttribute($field, reset($values) ?: null);
            }
        }

        $attributes = [
            'original_filename' => trim((string) $this->edit['original_filename']),
            'is_active' => (bool) ($this->edit['is_active'] ?? true),
        ];

        if (MediaLibrary::licenseEnabled()) {
            $attributes['credit'] = filled($this->edit['credit'] ?? null) ? trim((string) $this->edit['credit']) : null;
            $attributes['license'] = filled($this->edit['license'] ?? null) ? (string) $this->edit['license'] : null;

            if (MediaLibrary::hasColumn('license_expires_at')) {
                $attributes['license_expires_at'] = $this->edit['license_expires_at'] ?: null;
            }
        }

        $media->forceFill($attributes);
        $changes = array_keys($media->getDirty());
        $media->save();

        if (MediaLibrary::tagsEnabled()) {
            $this->syncTags((int) $media->getKey(), (array) ($this->edit['tags'] ?? []));

            // A disk source with sidecars keeps the tags next to the file too.
            if (DiskSource::active()) {
                app(DiskSource::class)->writeSidecar($media);
            }
        }

        if (MediaLibrary::hasColumn('visibility') && ($this->edit['visibility'] ?? 'public') !== ($media->getAttribute('visibility') ?: 'public')) {
            $this->changeVisibility($media, (string) $this->edit['visibility']);
            $changes[] = 'visibility';
        }

        event(new MediaUpdated($media, $this->userId(), ['fields' => array_values(array_unique($changes))]));
        $this->toastSuccess(trans('media-library::media-library.flash.saved'));
    }

    public function setFocalPoint(int $id, float $x, float $y): void
    {
        abort_unless(MediaLibrary::focalPointEnabled(), 403);
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('update', $media);

        $media->forceFill(['focal_x' => round(max(0, min(1, $x)), 4), 'focal_y' => round(max(0, min(1, $y)), 4)])->save();
        Conversions::queue($media);

        event(new MediaUpdated($media, $this->userId(), ['fields' => ['focal_point']]));
        $this->toastSuccess(trans('media-library::media-library.focal.saved'));
    }

    public function restoreVersion(int $versionId): void
    {
        $version = MediaVersion::query()->findOrFail($versionId);
        $media = MediaLibrary::query()->findOrFail($version->media_id);
        Gate::authorize('update', $media);

        try {
            app(Versions::class)->restore($media, $version, $this->userId());
        } catch (Throwable $e) {
            report($e);
            $this->toastError(trans('media-library::media-library.errors.edit_failed'));

            return;
        }

        $this->toastSuccess(trans('media-library::media-library.versions.restored', ['version' => $version->version]));
    }

    public function deleteVersion(int $versionId): void
    {
        $version = MediaVersion::query()->findOrFail($versionId);
        Gate::authorize('update', MediaLibrary::query()->findOrFail($version->media_id));

        app(Versions::class)->forget($version);
    }

    // ------------------------------------------------------------------
    // Captions (video and audio)
    // ------------------------------------------------------------------

    public function addCaption(): void
    {
        $media = MediaLibrary::query()->findOrFail($this->detailId);
        Gate::authorize('update', $media);
        abort_unless(Captions::enabled() && Captions::supports($media), 403);

        $this->validate([
            'captionUpload' => ['required', 'file', 'max:'.(int) config('media-library.captions.max_kb', 512)],
            'captionLang' => ['required', 'string', 'max:16'],
            'captionLabel' => ['nullable', 'string', 'max:60'],
        ], [], [
            'captionUpload' => trans('media-library::media-library.captions.file'),
            'captionLang' => trans('media-library::media-library.captions.language'),
        ]);

        try {
            app(Captions::class)->add($media, $this->captionUpload, $this->captionLang, $this->captionLabel, Captions::all($media) === []);
        } catch (UploadRejected $e) {
            $this->addError('captionUpload', $e->getMessage());

            return;
        }

        // A transcript filled from the subtitles shows up in the form.
        if (Captions::transcriptsEnabled() && MediaLibrary::isTranslatable($media, 'transcript')) {
            foreach (array_keys(MediaLibrary::locales()) as $locale) {
                if (blank($this->edit['transcript'][$locale] ?? null)) {
                    $this->edit['transcript'][$locale] = (string) ($media->getTranslation('transcript', $locale, false) ?? '');
                }
            }
        }

        $this->reset('captionUpload', 'captionLabel');
        event(new MediaUpdated($media, $this->userId(), ['fields' => ['captions']]));
        $this->toastSuccess(trans('media-library::media-library.captions.added'));
    }

    public function removeCaption(string $lang): void
    {
        $media = MediaLibrary::query()->findOrFail($this->detailId);
        Gate::authorize('update', $media);

        app(Captions::class)->remove($media, $lang);
        event(new MediaUpdated($media, $this->userId(), ['fields' => ['captions']]));
        $this->toastSuccess(trans('media-library::media-library.captions.removed'));
    }

    public function defaultCaption(string $lang): void
    {
        $media = MediaLibrary::query()->findOrFail($this->detailId);
        Gate::authorize('update', $media);

        app(Captions::class)->makeDefault($media, $lang);
    }

    // ------------------------------------------------------------------
    // Tags
    // ------------------------------------------------------------------

    /** @return list<string> */
    protected function tagsOf(int $mediaId): array
    {
        $media = MediaLibrary::queryWithTrashed()->find($mediaId);

        return $media ? MediaLibrary::tags()->namesOf($media) : [];
    }

    /** @param  list<string>  $names */
    protected function syncTags(int $mediaId, array $names): void
    {
        if (($media = MediaLibrary::queryWithTrashed()->find($mediaId)) !== null) {
            MediaLibrary::tags()->sync($media, array_map('strval', $names));
        }
    }

    /** Tag (or untag) the selection. */
    public function bulkTag(string $name, bool $remove = false): void
    {
        if (! MediaLibrary::tagsEnabled() || trim($name) === '') {
            return;
        }

        foreach (MediaLibrary::query()->whereKey($this->selected)->get() as $media) {
            Gate::authorize('update', $media);

            $remove ? MediaLibrary::tags()->detach($media, $name) : MediaLibrary::tags()->attach($media, $name);
        }

        $this->toastSuccess(trans('media-library::media-library.flash.tagged', ['count' => count($this->selected)]));
    }

    // ------------------------------------------------------------------

    /** Public ↔ private: the file (and its conversions) moves between disks. */
    protected function changeVisibility(Model $media, string $visibility): void
    {
        $from = Storage::disk((string) $media->getAttribute('disk'));
        $toDisk = $visibility === 'private' ? (string) config('media-library.private.disk', 'local') : (string) config('media-library.disk', 'public');
        $to = Storage::disk($toDisk);
        $path = MediaLibrary::path($media);

        if ($toDisk !== $media->getAttribute('disk')) {
            $to->writeStream($path, $from->readStream($path), ['visibility' => $visibility === 'private' ? 'private' : 'public']);
            app(Captions::class)->move($media, (string) $media->getAttribute('disk'), $toDisk, $visibility === 'private' ? 'private' : 'public');
            app(Conversions::class)->purge($media);
            $from->delete($path);
        }

        $media->forceFill(['visibility' => $visibility, 'disk' => $toDisk])->save();
        Conversions::queue($media);
    }

    /** @return list<string> */
    protected function textFields(Model $media): array
    {
        $fields = array_filter(self::TEXT_FIELDS, fn (string $f): bool => $f !== 'description' || MediaLibrary::hasColumn('description'));

        // Video and audio also carry a transcript.
        if (Captions::transcriptsEnabled() && Captions::supports($media)) {
            $fields[] = 'transcript';
        }

        return $fields;
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int|string, string>
     */
    protected function userNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            return MediaLibrary::userModel()::query()->whereKey($ids)->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all();
        } catch (Throwable) {
            return [];
        }
    }
}
