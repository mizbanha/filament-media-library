<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Captions;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves private files (and their conversions) to whoever holds a link the
 * application signed — MediaLibrary::url() hands such links out, valid for
 * `private.url_ttl` minutes. The signature is the permission: it is checked by
 * the `signed` middleware before this runs.
 */
final class FileController
{
    public function __invoke(int|string $media, ?string $conversion = null): Response
    {
        $source = request()->query('source');

        return Sources::using(is_string($source) && Sources::exists($source) ? $source : null, fn (): Response => $this->serve($media, $conversion));
    }

    private function serve(int|string $media, ?string $conversion): Response
    {
        $record = MediaLibrary::model()::query()->findOrFail($media);

        $path = match (true) {
            $conversion === null => MediaLibrary::path($record),
            str_starts_with($conversion, 'caption-') => Captions::path($record, substr($conversion, 8)),
            default => Conversions::path($record, $conversion),
        };
        abort_if($path === null, 404);

        $disk = Storage::disk((string) $record->getAttribute('disk'));
        abort_unless($disk->exists($path), 404);

        $response = $disk->response($path, null, [
            'Cache-Control' => 'private, max-age='.((int) config('media-library.private.url_ttl', 30) * 60),
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // SVGs are served as files, never rendered as documents in the site's origin.
        if ($record->getAttribute('mime_type') === 'image/svg+xml') {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }

        return $response;
    }
}
