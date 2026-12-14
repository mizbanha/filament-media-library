<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\Events\MediaUploaded;
use Mizbanha\FilamentMediaLibrary\Events\MediaUploading;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Everything between "a file arrived" and "it is in the library", in order:
 *
 *   1. UploadGuard   type, size, double extension, pixels, macros, zip bombs,
 *                    rate limit, quota, virus scan; SVGs sanitised
 *   2. duplicates    same bytes already in the library → offer that one
 *   3. MediaUploading listeners may still refuse it
 *   4. ImageProcessor optimise, convert, watermark (per config / per batch)
 *   5. the storer    file on disk + record (BasicStorer, or the host's own)
 *   6. folder, tenant, checksum, then conversions are queued and
 *      MediaUploaded is fired (→ audit log)
 *
 * Throws UploadRejected with a message meant for the person uploading.
 */
class Ingest
{
    public function __construct(
        private readonly UploadGuard $guard,
        private readonly ImageProcessor $images,
    ) {}

    /**
     * @param  array<string, mixed>  $meta  title / alt_text / caption / is_active / visibility …
     * @param  array<string, mixed>  $options  per-upload choices (format, quality, optimize,
     *                                         watermark, allow_duplicate, accepted_types)
     */
    public function store(UploadedFile $file, array $meta, ?int $userId, ?int $folderId, array $options = []): Model
    {
        $accepted = isset($options['accepted_types']) && is_array($options['accepted_types']) ? $options['accepted_types'] : null;

        if (($reason = $this->guard->check($file, $userId, $accepted)) !== null) {
            throw new UploadRejected($reason);
        }

        if (($reason = $this->guard->sanitizeSvg($file)) !== null) {
            throw new UploadRejected($reason);
        }

        $checksum = hash_file('sha256', (string) $file->getRealPath()) ?: null;

        $mayDuplicate = ! empty($options['allow_duplicate']) && config('media-library.duplicates', 'warn') !== 'reject';

        if ($checksum !== null && ! $mayDuplicate && ($existing = $this->duplicateOf($checksum)) !== null) {
            throw new UploadRejected(trans('media-library::media-library.duplicate', ['name' => MediaLibrary::label($existing)]), (int) $existing->getKey());
        }

        $event = new MediaUploading($file, $userId, $folderId, $meta);
        event($event);

        if ($event->rejection !== null) {
            throw new UploadRejected($event->rejection);
        }

        $processed = $this->images->process($file, $options);

        // The processed copy is named for its new format (sunrise.webp); the
        // record should still know the file by the name it was uploaded with.
        $meta['original_filename'] ??= $file->getClientOriginalName();
        $meta['folder_id'] = $folderId;
        $meta['checksum'] = $checksum;
        $meta['uuid'] = (string) Str::uuid();

        if (MediaLibrary::tenancyEnabled()) {
            $meta['tenant_id'] = MediaLibrary::tenantId();
        }

        try {
            $media = app((string) (config('media-library.storer') ?: BasicStorer::class))->store($processed, $meta, $userId);
        } finally {
            if ($processed !== $file) {
                @unlink((string) $processed->getRealPath());
            }
        }

        $extra = [];

        if ($folderId !== null && MediaLibrary::foldersEnabled()) {
            $extra['folder_id'] = $folderId;
        }

        foreach (['uuid' => $meta['uuid'], 'checksum' => $checksum, 'tenant_id' => $meta['tenant_id'] ?? null] as $column => $value) {
            if ($value !== null && MediaLibrary::hasColumn($column) && $media->getAttribute($column) === null) {
                $extra[$column] = $value;
            }
        }

        if ($extra !== []) {
            // forceFill: these are the package's columns, not in the host's $fillable.
            $media->forceFill($extra)->save();
        }

        Conversions::queue($media);
        event(new MediaUploaded($media, $userId, ['name' => $meta['original_filename'], 'size' => $media->getAttribute('size_bytes')], $folderId));

        return $media;
    }

    private function duplicateOf(string $checksum): ?Model
    {
        if (config('media-library.duplicates', 'warn') === 'allow' || ! MediaLibrary::hasColumn('checksum')) {
            return null;
        }

        // A copy the person cannot see is not offered: its name and id would leak.
        return MediaLibrary::query()->where('checksum', $checksum)->get()->first(fn (Model $m): bool => MediaLibrary::canView($m));
    }
}
