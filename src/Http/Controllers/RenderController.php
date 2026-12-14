<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\ImageProcessor;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Symfony\Component\HttpFoundation\Response;

/**
 * On-the-fly renditions (what Glide does for Curator): any size, fit and
 * format of a library image, from a URL MediaLibrary::renderUrl() signed — so
 * nobody can make the server render arbitrary sizes. Each rendition is made
 * once and kept on the media's disk next to its other conversions.
 *
 *   w-640,h-360,fit-crop,fm-webp,q-75,blur-0   (crop honours the focal point)
 */
final class RenderController
{
    public function __invoke(string $media, string $params, Conversions $conversions, ImageProcessor $images): Response
    {
        $source = request()->query('source');

        return Sources::using(is_string($source) && Sources::exists($source) ? $source : null, fn (): Response => $this->serve($media, $params, $conversions, $images));
    }

    private function serve(string $media, string $params, Conversions $conversions, ImageProcessor $images): Response
    {
        $query = MediaLibrary::model()::query();
        $record = MediaLibrary::hasColumn('uuid') && ! ctype_digit($media)
            ? $query->where('uuid', $media)->firstOrFail()
            : $query->findOrFail($media);

        abort_unless(in_array((string) $record->getAttribute('mime_type'), ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'], true), 404);

        $p = $this->parse($params);
        $format = in_array($p['fm'] ?? null, $images->availableFormats(), true) ? (string) $p['fm'] : 'webp';
        $disk = Storage::disk((string) $record->getAttribute('disk'));
        $cached = $conversions->directory($record).'/render-'.substr(hash('sha256', $params.'|'.$record->getAttribute('version')), 0, 16).'.'.$format;

        if (! $disk->exists($cached)) {
            $binary = (string) $disk->get(MediaLibrary::path($record));
            // Files of a disk source never passed the upload checks.
            abort_if(MediaLibrary::tooManyPixels($binary), 422);
            $image = $images->manager()->decodeBinary($binary);
            $max = (int) config('media-library.render.max_size', 3000);
            $width = isset($p['w']) ? min($max, max(1, (int) $p['w'])) : null;
            $height = isset($p['h']) ? min($max, max(1, (int) $p['h'])) : null;

            $image = $conversions->fit($image, $width, $height, in_array($p['fit'] ?? 'contain', ['crop', 'contain', 'fill'], true) ? (string) ($p['fit'] ?? 'contain') : 'contain', MediaLibrary::focalPoint($record));

            if (($blur = min(100, (int) ($p['blur'] ?? 0))) > 0) {
                $image->blur($blur);
            }

            $disk->put($cached, $images->encodeImage($image, $format, isset($p['q']) ? max(1, min(100, (int) $p['q'])) : 80), MediaLibrary::isPrivate($record) ? 'private' : 'public');
        }

        return $disk->response($cached, null, [
            'Cache-Control' => MediaLibrary::isPrivate($record) ? 'private, max-age=600' : 'public, max-age=31536000, immutable',
        ]);
    }

    /** @return array<string, string> */
    private function parse(string $params): array
    {
        $out = [];

        foreach (explode(',', $params) as $pair) {
            [$key, $value] = array_pad(explode('-', $pair, 2), 2, '');

            if (in_array($key, ['w', 'h', 'fit', 'fm', 'q', 'blur'], true) && preg_match('/^[a-z0-9]{1,8}$/', $value) === 1) {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
