<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Where a new file goes and what it is called, from `media-library.directory`
 * and `media-library.filename`:
 *
 *   directory  'media', 'media/{Y}/{m}', 'tenants/{tenant}/media', 'media/{folder}'
 *   filename   'uuid'      9b2f…e1.webp (default: unguessable, never collides)
 *              'original'  sunrise-over-tehran-4k2p.webp (readable; a short suffix keeps it unique)
 *              a callable  fn (UploadedFile $file, string $extension): string
 */
final class PathGenerator
{
    /** @return array{0: string, 1: string} directory (no slashes around it) and filename */
    public static function for(UploadedFile $file, string $extension, ?int $folderId = null, ?string $originalName = null): array
    {
        $directory = strtr((string) config('media-library.directory', 'media'), [
            '{Y}' => date('Y'),
            '{m}' => date('m'),
            '{d}' => date('d'),
            '{tenant}' => MediaLibrary::tenantId() ?? 'shared',
            '{folder}' => $folderId === null ? 'root' : (string) $folderId,
        ]);

        $strategy = config('media-library.filename', 'uuid');

        $filename = match (true) {
            is_callable($strategy) => (string) $strategy($file, $extension),
            $strategy === 'original' => (Str::slug(pathinfo($originalName ?? $file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file')
                .'-'.Str::lower(Str::random(5)).'.'.$extension,
            default => Str::uuid()->toString().'.'.$extension,
        };

        return [trim($directory, '/'), $filename];
    }
}
