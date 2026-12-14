<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\ChunkedUploads;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\ImageProcessor;
use Mizbanha\FilamentMediaLibrary\Support\RemoteFetcher;
use Mizbanha\FilamentMediaLibrary\Support\S3Multipart;
use Mizbanha\FilamentMediaLibrary\Support\UploadGuard;
use Mizbanha\FilamentMediaLibrary\Support\UploadRejected;
use Mizbanha\FilamentMediaLibrary\Support\Versions;
use Throwable;

/**
 * Files arriving: chunked (the browser's default path), Livewire's own
 * temporary upload, a link, or straight to S3 — all ending in the same
 * Ingest pipeline. Answers {ok, id} or {ok: false, error, duplicate?, held?}.
 */
trait ReceivesUploads
{
    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    /**
     * The file Livewire just uploaded (kept for API users and tests; the
     * library UI sends chunks).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function storeUpload(array $options = []): array
    {
        try {
            $this->validate(['upload' => ['required', 'file']]);
        } catch (ValidationException $e) {
            return ['ok' => false, 'error' => (string) collect($e->errors())->flatten()->first()];
        }

        try {
            return $this->ingest($this->upload, $options);
        } finally {
            $this->upload = null;
        }
    }

    /**
     * A chunked upload whose last piece arrived.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function storeChunked(string $uploadId, array $options = []): array
    {
        try {
            $file = app(ChunkedUploads::class)->complete($uploadId, (int) auth()->id());
        } catch (Throwable) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.upload_failed')];
        }

        return $this->ingest($file, $options, holdOnDuplicate: true);
    }

    /**
     * A file held back because the same bytes were already in the library:
     * store it anyway, or drop it.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function storeHeld(string $token, array $options = [], bool $keep = true): array
    {
        $file = $this->heldFile($token);

        if ($file === null) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.upload_failed')];
        }

        if (! $keep) {
            @unlink((string) $file->getRealPath());
            session()->forget('media-library.held.'.$token);

            return ['ok' => true];
        }

        session()->forget('media-library.held.'.$token);

        return $this->ingest($file, ['allow_duplicate' => true] + $options);
    }

    /** The duplicate's existing copy is what the person wants: select it. */
    public function useExisting(int $id): void
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('view', $media);

        if (! $this->manage) {
            $this->multiple ? $this->selected = array_values(array_unique([...$this->selected, $id])) : $this->selected = [$id];
        }

        if ($media->getAttribute('folder_id') !== $this->folderId && ! filled($this->search)) {
            $this->openFolder($media->getAttribute('folder_id') === null ? null : (int) $media->getAttribute('folder_id'));
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function importUrl(string $url, array $options = []): array
    {
        if (! config('media-library.uploads.from_url', true)) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.forbidden')];
        }

        try {
            $file = app(RemoteFetcher::class)->fetch(trim($url));
        } catch (UploadRejected $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => trans('media-library::media-library.remote.failed')];
        }

        return $this->ingest($file, $options);
    }

    // ------------------------------------------------------------------
    // S3 direct
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function s3Initiate(string $name, string $type, int $size): array
    {
        abort_unless(S3Multipart::available() && Gate::allows('create', MediaLibrary::model()), 403);
        abort_if($size > MediaLibrary::maxSizeKb() * 1024, 422);

        return app(S3Multipart::class)->initiate($name, $type);
    }

    /**
     * @param  list<int>  $parts
     * @return array<int, string>
     */
    public function s3Sign(string $key, string $uploadId, array $parts): array
    {
        abort_unless(S3Multipart::available() && Gate::allows('create', MediaLibrary::model()), 403);

        return app(S3Multipart::class)->sign($key, $uploadId, $parts);
    }

    /**
     * @param  list<array{PartNumber: int, ETag: string}>  $parts
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function s3Complete(string $key, string $uploadId, array $parts, string $name, array $options = []): array
    {
        abort_unless(S3Multipart::available() && Gate::allows('create', MediaLibrary::model()), 403);

        try {
            $file = app(S3Multipart::class)->complete($key, $uploadId, $parts, $name);
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => trans('media-library::media-library.errors.storage_failed')];
        }

        return $this->ingest($file, $options, holdOnDuplicate: true);
    }

    public function s3Abort(string $key, string $uploadId): void
    {
        if (S3Multipart::available()) {
            rescue(fn () => app(S3Multipart::class)->abort($key, $uploadId), report: false);
        }
    }

    // ------------------------------------------------------------------
    // Replace, posters
    // ------------------------------------------------------------------

    /**
     * New bytes for an existing record (same id, so every use updates; the old
     * file is kept as a version). The new file must be of the same kind.
     */
    public function replaceFile(int $id, string $uploadId): array
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('update', $media);

        try {
            $file = app(ChunkedUploads::class)->complete($uploadId, (int) auth()->id());
        } catch (Throwable) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.upload_failed')];
        }

        try {
            $mime = (string) $file->getMimeType();

            if (MediaLibrary::kind($mime) !== MediaLibrary::kind($media)) {
                return ['ok' => false, 'error' => trans('media-library::media-library.replace.kind_mismatch')];
            }

            if (($reason = app(UploadGuard::class)->check($file, $this->userId())) !== null) {
                return ['ok' => false, 'error' => $reason];
            }

            $processed = app(ImageProcessor::class)->process($file);

            app(Versions::class)->swap($media, (string) file_get_contents((string) $processed->getRealPath()), 'replace', $this->userId(), [
                'mime_type' => (string) $processed->getMimeType(),
                'extension' => strtolower($processed->getClientOriginalExtension() ?: (string) $processed->guessExtension()),
                'original_filename' => $file->getClientOriginalName(),
            ]);

            if ($processed !== $file) {
                @unlink((string) $processed->getRealPath());
            }
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => trans('media-library::media-library.errors.upload_failed')];
        } finally {
            @unlink((string) $file->getRealPath());
        }

        $this->toastSuccess(trans('media-library::media-library.replace.done'));

        return ['ok' => true, 'id' => $id];
    }

    /** A poster the browser rendered for a PDF or video the server could not. */
    public function storePoster(int $id, string $dataUrl): void
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('update', $media);

        if (! in_array(MediaLibrary::kind($media), ['pdf', 'video'], true) || ! preg_match('#^data:image/(png|jpeg|webp);base64,#', $dataUrl)) {
            return;
        }

        $binary = base64_decode(substr($dataUrl, (int) strpos($dataUrl, ',') + 1), true);

        if ($binary !== false && strlen($binary) <= 5 * 1024 * 1024) {
            rescue(fn () => app(Conversions::class)->storePoster($media, $binary));
        }
    }

    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function ingest(UploadedFile $file, array $options, bool $holdOnDuplicate = false): array
    {
        if (! Gate::allows('create', MediaLibrary::model())) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.forbidden')];
        }

        if (! $this->access()->canUpload($this->folderId)) {
            return ['ok' => false, 'error' => trans('media-library::media-library.errors.forbidden')];
        }

        $title = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $isTranslatable = MediaLibrary::isTranslatable(new (MediaLibrary::model()), 'title');

        // The field's own type limit applies to new files too.
        if (($this->constraints['accept'] ?? null) !== null) {
            $options['accepted_types'] = (array) $this->constraints['accept'];
        }

        $hold = false;

        try {
            $media = MediaLibrary::store(
                $file,
                [
                    // The name the editor knows the file by, as a starting title.
                    'title' => $isTranslatable ? [app()->getLocale() => $title] : $title,
                    'is_active' => true,
                ],
                $this->userId(),
                $this->folderId,
                $options,
            );
        } catch (UploadRejected $e) {
            $answer = ['ok' => false, 'error' => $e->getMessage()];

            if ($e->duplicateOf !== null) {
                $answer['duplicate'] = $e->duplicateOf;

                if ($holdOnDuplicate) {
                    $answer['held'] = $this->hold($file);
                    $hold = true;
                }
            }

            return $answer;
        } catch (FilesystemException $e) {
            // The file reached the server but the storage disk refused it.
            report($e);

            return ['ok' => false, 'error' => trans('media-library::media-library.errors.storage_failed')];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => trans('media-library::media-library.errors.upload_failed')];
        } finally {
            if (! $hold && ! $file instanceof TemporaryUploadedFile) {
                @unlink((string) $file->getRealPath());
            }
        }

        // A fresh upload is usually what the editor wants to use.
        if (! $this->manage) {
            $this->multiple ? $this->selected[] = (int) $media->getKey() : $this->selected = [(int) $media->getKey()];
        }

        return ['ok' => true, 'id' => (int) $media->getKey(), 'poster' => $this->wantsBrowserPoster($media)];
    }

    /** A PDF or video the server cannot make a poster for: the browser will. */
    protected function wantsBrowserPoster(Model $media): bool
    {
        return match (MediaLibrary::kind($media)) {
            'pdf' => ! extension_loaded('imagick'),
            'video' => ! config('media-library.ffmpeg.enabled', true)
                || ! rescue(fn () => Process::run([(string) config('media-library.ffmpeg.ffmpeg', 'ffmpeg'), '-version'])->successful(), false, false),
            default => false,
        } && MediaLibrary::hasColumn('conversions');
    }

    private function hold(UploadedFile $file): string
    {
        $token = bin2hex(random_bytes(12));
        $path = app(ChunkedUploads::class)->directory().'/held-'.$token;
        @rename((string) $file->getRealPath(), $path);
        session()->put('media-library.held.'.$token, ['path' => $path, 'name' => $file->getClientOriginalName()]);

        return $token;
    }

    private function heldFile(string $token): ?UploadedFile
    {
        $held = session()->get('media-library.held.'.$token);

        if (! is_array($held) || ! is_file((string) $held['path'])) {
            return null;
        }

        return new UploadedFile((string) $held['path'], (string) $held['name'], null, null, true);
    }
}
