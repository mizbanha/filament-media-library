<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\BasicStorer;
use Mizbanha\FilamentMediaLibrary\Support\ChunkedUploads;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\ImageProcessor;
use Mizbanha\FilamentMediaLibrary\Support\Versions;
use Throwable;

/**
 * Saving the image editor's work.
 *
 * The editor renders the finished image in the browser at full resolution
 * (geometry, colour, filters, annotations, watermark — what was seen is what
 * is saved, text included, in any script) and sends it as a chunked upload;
 * here it is checked to be a real image, encoded in the file's own format and
 * swapped in (the old file kept as a version) or stored as a copy.
 *
 * applyEdit() keeps the server-side operations for API callers.
 */
trait EditsImages
{
    /**
     * @param  array<string, mixed>  $meta  optional: format (keep|webp|jpeg|png|avif)
     */
    public function saveEditedImage(int $id, string $uploadId, bool $asCopy = false, array $meta = []): void
    {
        $media = $this->editableMedia($id, $asCopy);

        try {
            $file = app(ChunkedUploads::class)->complete($uploadId, (int) auth()->id());
        } catch (Throwable) {
            $this->toastError(trans('media-library::media-library.errors.edit_failed'));

            return;
        }

        try {
            $processor = app(ImageProcessor::class);
            $raw = (string) file_get_contents((string) $file->getRealPath());

            if ($processor->dimensions($raw) === [0, 0] || MediaLibrary::tooManyPixels($raw)) {
                throw new \RuntimeException('Not an image.');
            }

            $format = in_array($meta['format'] ?? 'keep', $processor->availableFormats(), true) ? (string) $meta['format'] : $this->formatOf($media);
            $binary = $processor->encodeImage($processor->manager()->decodeBinary($raw), $format, (int) config('media-library.processing.quality', 82));

            $this->storeEdit($media, $binary, $format, $asCopy);
        } catch (Throwable $e) {
            report($e);
            $this->toastError(trans('media-library::media-library.errors.edit_failed'));
        } finally {
            @unlink((string) $file->getRealPath());
        }
    }

    /**
     * Server-side operations (rotate, flip, crop, light) — for API callers.
     *
     * @param  array<string, mixed>  $ops
     */
    public function applyEdit(int $id, array $ops, bool $asCopy = false): void
    {
        $media = $this->editableMedia($id, $asCopy);
        $disk = Storage::disk((string) $media->getAttribute('disk'));

        try {
            $binary = app(ImageProcessor::class)->edit((string) $disk->get(MediaLibrary::path($media)), (string) $media->getAttribute('mime_type'), $ops);
            $this->storeEdit($media, $binary, $this->formatOf($media), $asCopy);
        } catch (Throwable $e) {
            report($e);
            $this->toastError(trans('media-library::media-library.errors.edit_failed'));
        }
    }

    /**
     * A named crop (curation) framed in the editor: the box is in fractions of
     * the original image.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $box
     */
    public function saveCuration(int $id, string $name, array $box): void
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('update', $media);

        $preset = (array) (config('media-library.editor.curations.'.$name) ?? []);

        if ($preset === []) {
            return;
        }

        try {
            app(Conversions::class)->curate($media, $name, $box, $preset['width'] ?? null, $preset['height'] ?? null, $preset['format'] ?? null);
        } catch (Throwable $e) {
            report($e);
            $this->toastError(trans('media-library::media-library.errors.edit_failed'));

            return;
        }

        $this->toastSuccess(trans('media-library::media-library.curations.saved', ['name' => $preset['label'] ?? $name]));
    }

    public function forgetCuration(int $id, string $name): void
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('update', $media);
        app(Conversions::class)->forgetCuration($media, $name);
    }

    /** @return array<string, array{x: float, y: float, w: float, h: float}> */
    public function curationsOf(int $id): array
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('view', $media);

        return array_map(
            fn (array $c): array => ['x' => (float) $c['x'], 'y' => (float) $c['y'], 'w' => (float) $c['w'], 'h' => (float) $c['h']],
            Conversions::curations($media),
        );
    }

    private function editableMedia(int $id, bool $asCopy): Model
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('view', $media);
        Gate::authorize($asCopy ? 'create' : 'update', $asCopy ? MediaLibrary::model() : $media);
        abort_unless(MediaLibrary::isEditable($media), 403);

        return $media;
    }

    private function formatOf(Model $media): string
    {
        return match ((string) $media->getAttribute('mime_type')) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            default => 'jpeg',
        };
    }

    private function storeEdit(Model $media, string $binary, string $format, bool $asCopy): void
    {
        $extension = $format === 'jpeg' ? 'jpg' : $format;
        $mime = 'image/'.$format;

        if (! $asCopy) {
            app(Versions::class)->swap($media, $binary, 'edit', $this->userId(), ['mime_type' => $mime, 'extension' => $extension]);
            $this->toastSuccess(trans('media-library::media-library.flash.edited'));

            return;
        }

        $temp = tempnam(sys_get_temp_dir(), 'mlib');
        file_put_contents((string) $temp, $binary);

        $base = pathinfo((string) $media->getAttribute('original_filename'), PATHINFO_FILENAME) ?: 'image';
        $file = new UploadedFile((string) $temp, $base.'-'.trans('media-library::media-library.editor.copy_suffix').'.'.$extension, $mime, null, true);

        $meta = ['is_active' => (bool) $media->getAttribute('is_active'), 'folder_id' => $media->getAttribute('folder_id')];

        foreach (['title', 'alt_text', 'caption'] as $field) {
            $meta[$field] = MediaLibrary::isTranslatable($media, $field) ? $media->getTranslations($field) : $media->getAttribute($field);
        }

        try {
            // Straight to the storer: the pixels are final, no second pass of
            // resizing or watermarking.
            $copy = app((string) (config('media-library.storer') ?: BasicStorer::class))->store($file, $meta, $this->userId());

            $extra = ['folder_id' => $media->getAttribute('folder_id')];

            if (MediaLibrary::tenancyEnabled() && MediaLibrary::hasColumn('tenant_id')) {
                $extra['tenant_id'] = $media->getAttribute('tenant_id');
            }

            if (MediaLibrary::hasColumn('uuid') && ! $copy->getAttribute('uuid')) {
                $extra['uuid'] = (string) Str::uuid();
            }

            $copy->forceFill($extra)->save();
            Conversions::queue($copy);
        } finally {
            @unlink((string) $temp);
        }

        $this->showDetails((int) $copy->getKey());
        $this->toastSuccess(trans('media-library::media-library.flash.copied_edit'));
    }
}
