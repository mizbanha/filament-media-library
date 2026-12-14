<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieFile;

/**
 * "Spatie mode": every library item keeps its file in spatie/laravel-medialibrary
 * (collection "file"), so Spatie's storage, path generators, conversions and
 * responsive images do the work, while folders, tags, translations, focal
 * points and the whole UI stay the library's.
 *
 * Spatie's own table is also called `media`, so in this mode the library's
 * table is renamed: 'tables' => ['media' => 'library_media'] (the installer
 * sets it). Conversions come from `media-library.conversions`.
 */
class SpatieMedia extends Media implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')
            ->singleFile()
            ->withResponsiveImagesIf(fn (): bool => (bool) config('media-library.responsive.enabled', true))
            ->useDisk((string) config('media-library.disk', 'public'));
    }

    public function registerMediaConversions(?SpatieFile $media = null): void
    {
        foreach (Conversions::definitions() as $name => $def) {
            $conversion = $this->addMediaConversion($name)
                ->format($def['format'])
                ->quality($def['quality'])
                ->performOnCollections('file');

            if ($def['fit'] === 'crop' && $def['width'] && $def['height']) {
                $conversion->fit(Fit::Crop, $def['width'], $def['height']);
            } elseif ($def['fit'] === 'fill' && $def['width'] && $def['height']) {
                $conversion->fit(Fit::Fill, $def['width'], $def['height']);
            } else {
                $conversion->fit(Fit::Max, $def['width'] ?? 99999, $def['height'] ?? 99999);
            }
        }
    }

    public function file(): ?SpatieFile
    {
        return $this->getFirstMedia('file');
    }

    public function url(): ?string
    {
        return $this->file()?->getUrl();
    }

    public function path(): string
    {
        return (string) $this->file()?->getPathRelativeToRoot();
    }

    /** MediaLibrary::conversionUrl asks this first: Spatie knows its conversions. */
    public function libraryConversionUrl(string $name): ?string
    {
        $file = $this->file();

        if ($file === null) {
            return null;
        }

        if ($file->hasGeneratedConversion($name)) {
            return $file->getUrl($name);
        }

        // A named crop made in the editor is still the library's.
        $curation = Conversions::curations($this)[$name]['path'] ?? null;

        return is_string($curation) ? Storage::disk((string) $this->disk)->url($curation) : null;
    }

    /** Spatie's responsive images, for srcset. */
    public function librarySrcset(): string
    {
        return (string) $this->file()?->getSrcset();
    }

    /** Versions::swap hands the new bytes here: Spatie replaces the single file. */
    public function swapLibraryFile(string $binary, string $extension): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'mlsp').'.'.$extension;
        file_put_contents($temp, $binary);

        $file = $this->addMedia($temp)
            ->usingFileName(pathinfo((string) $this->filename, PATHINFO_FILENAME).'-'.substr(md5($binary), 0, 6).'.'.$extension)
            ->toMediaCollection('file');

        $size = @getimagesizefromstring($binary);

        $this->forceFill([
            'directory' => trim(dirname($file->getPathRelativeToRoot()), './') ?: null,
            'filename' => $file->file_name,
            'size_bytes' => strlen($binary),
            'width' => $size !== false ? (int) $size[0] : null,
            'height' => $size !== false ? (int) $size[1] : null,
        ])->save();
    }
}
