<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageInterface;
use Mizbanha\FilamentMediaLibrary\Events\ConversionsGenerated;
use Mizbanha\FilamentMediaLibrary\Jobs\GenerateConversions;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * Derived files: named sizes (`media-library.conversions`), responsive widths
 * for srcset, a tiny placeholder, a poster for videos and PDFs, and the
 * per-image named crops ("curations") made in the editor.
 *
 * All of them live next to the file under conversions/{stem}/ and are listed
 * in the record's `conversions` / `curations` JSON, so a URL never needs a
 * disk lookup. Hosts whose table lacks those columns simply get the original.
 */
class Conversions
{
    public function __construct(private readonly ImageProcessor $images) {}

    // ------------------------------------------------------------------
    // Reading
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{width: int|null, height: int|null, fit: string, format: string, quality: int}>
     */
    public static function definitions(): array
    {
        $out = [];

        foreach ((array) config('media-library.conversions', []) as $name => $def) {
            if (! is_array($def)) {
                continue;
            }

            $out[(string) $name] = [
                'width' => isset($def['width']) ? (int) $def['width'] : null,
                'height' => isset($def['height']) ? (int) $def['height'] : null,
                'fit' => in_array($def['fit'] ?? 'contain', ['crop', 'contain', 'fill'], true) ? (string) ($def['fit'] ?? 'contain') : 'contain',
                'format' => (string) ($def['format'] ?? config('media-library.responsive.formats.0', 'webp')),
                'quality' => (int) ($def['quality'] ?? config('media-library.processing.quality', 82)),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function stored(Model $media): array
    {
        if (! MediaLibrary::hasColumn('conversions')) {
            return [];
        }

        $value = $media->getAttribute('conversions');

        return is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
    }

    /** @return array<string, array<string, mixed>> */
    public static function curations(Model $media): array
    {
        if (! MediaLibrary::hasColumn('curations')) {
            return [];
        }

        $value = $media->getAttribute('curations');

        return is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
    }

    /** The stored path of a conversion, curation or poster; null when there is none (yet). */
    public static function path(Model $media, string $name): ?string
    {
        $curation = self::curations($media)[$name]['path'] ?? null;

        if (is_string($curation)) {
            return $curation;
        }

        $entry = self::stored($media)[$name] ?? null;

        return is_array($entry) && isset($entry['path']) ? (string) $entry['path'] : null;
    }

    /**
     * @return list<array{width: int, path: string}>
     */
    public static function responsive(Model $media, ?string $format = null): array
    {
        $all = self::stored($media)['responsive'] ?? [];

        if (! is_array($all) || $all === []) {
            return [];
        }

        $format ??= (string) array_key_first($all);

        return array_values(array_filter((array) ($all[$format] ?? []), 'is_array'));
    }

    /** @return list<string> */
    public static function responsiveFormats(Model $media): array
    {
        return array_keys((array) (self::stored($media)['responsive'] ?? []));
    }

    public static function placeholder(Model $media): ?string
    {
        $value = self::stored($media)['placeholder'] ?? null;

        return is_string($value) ? $value : null;
    }

    public static function queue(Model $media): void
    {
        // Spatie mode: Spatie queues its own conversions.
        if (! MediaLibrary::hasColumn('conversions') || ! config('media-library.conversions_enabled', true) || method_exists($media, 'libraryConversionUrl')) {
            return;
        }

        $job = new GenerateConversions((int) $media->getKey(), Sources::current());
        $queue = config('media-library.conversions_queue');

        if ($queue === 'sync') {
            dispatch_sync($job);

            return;
        }

        dispatch($queue ? $job->onQueue((string) $queue) : $job)->afterCommit();
    }

    // ------------------------------------------------------------------
    // Writing
    // ------------------------------------------------------------------

    /** (Re)build every derived file of one record. */
    public function generate(Model $media): void
    {
        if (! MediaLibrary::hasColumn('conversions')) {
            return;
        }

        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $base = $this->directory($media);
        $kind = MediaLibrary::kind($media);
        $out = [];
        $poster = null;

        // Keep a poster the browser sent (PDFs where the server cannot render one).
        $previous = self::stored($media);
        $this->purge($media, keepPoster: true);

        try {
            if ($kind === 'video') {
                [$poster, $duration] = $this->videoPoster($media);

                if ($duration !== null && MediaLibrary::hasColumn('duration')) {
                    $media->forceFill(['duration' => $duration]);
                }
            } elseif ($kind === 'audio') {
                $duration = $this->probeDuration($media);

                if ($duration !== null && MediaLibrary::hasColumn('duration')) {
                    $media->forceFill(['duration' => $duration]);
                }
            } elseif ($kind === 'pdf') {
                $poster = $this->pdfPoster($media);
                $this->countPdfPages($media);
            }

            if ($poster === null && isset($previous['poster']['path']) && $disk->exists($previous['poster']['path'])) {
                $poster = (string) $disk->get($previous['poster']['path']);
                $out['poster'] = $previous['poster'];
            } elseif ($poster !== null) {
                $path = $base.'/poster.jpg';
                $disk->put($path, $poster, $this->visibility($media));
                $out['poster'] = ['path' => $path, 'size' => strlen($poster)];
            }

            $source = match (true) {
                $kind === 'image' => (string) $disk->get(MediaLibrary::path($media)),
                $poster !== null => $poster,
                default => null,
            };

            if ($source !== null) {
                $out += $this->fromImage($media, $source, $base, $kind === 'image');
            }
        } catch (Throwable $e) {
            report($e);
        }

        $media->forceFill(['conversions' => $out === [] ? null : $out])->saveQuietly();
        $this->regenerateCurations($media);

        event(new ConversionsGenerated($media));
    }

    /**
     * Named sizes, responsive widths and the placeholder from one image.
     *
     * @return array<string, mixed>
     */
    private function fromImage(Model $media, string $binary, string $base, bool $responsive): array
    {
        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $manager = $this->images->manager();
        $focal = MediaLibrary::focalPoint($media);
        $available = $this->images->availableFormats();
        $out = [];

        $original = $manager->decodeBinary($binary);

        if ($original->isAnimated()) {
            $original->removeAnimation();
        }

        foreach (self::definitions() as $name => $def) {
            $format = in_array($def['format'], $available, true) ? $def['format'] : 'jpeg';
            $image = $this->fit(clone $original, $def['width'], $def['height'], $def['fit'], $focal);
            $encoded = $this->images->encodeImage($image, $format, $def['quality']);
            $path = $base.'/'.$name.'.'.($format === 'jpeg' ? 'jpg' : $format);
            $disk->put($path, $encoded, $this->visibility($media));
            $out[$name] = ['path' => $path, 'width' => $image->width(), 'height' => $image->height(), 'size' => strlen($encoded)];
        }

        if ($responsive && config('media-library.responsive.enabled', true)) {
            $widths = array_map('intval', (array) config('media-library.responsive.widths', [320, 640, 960, 1280, 1920]));
            $formats = array_values(array_intersect((array) config('media-library.responsive.formats', ['webp']), $available));
            $quality = (int) config('media-library.responsive.quality', 80);

            foreach ($formats as $format) {
                foreach ($widths as $width) {
                    if ($width >= $original->width()) {
                        continue;
                    }

                    $image = (clone $original)->scaleDown($width);
                    $encoded = $this->images->encodeImage($image, $format, $quality);
                    $path = "{$base}/w{$width}.{$format}";
                    $disk->put($path, $encoded, $this->visibility($media));
                    $out['responsive'][$format][] = ['width' => $image->width(), 'path' => $path];
                }

                // The full width as the last candidate, in this format too.
                $encoded = $this->images->encodeImage(clone $original, $format, $quality);
                $path = "{$base}/w{$original->width()}.{$format}";
                $disk->put($path, $encoded, $this->visibility($media));
                $out['responsive'][$format][] = ['width' => $original->width(), 'path' => $path];
            }
        }

        if (config('media-library.responsive.placeholder', true)) {
            $tiny = $this->images->encodeImage((clone $original)->scaleDown(24, 24), in_array('webp', $available, true) ? 'webp' : 'jpeg', 40);
            $out['placeholder'] = 'data:image/'.(in_array('webp', $available, true) ? 'webp' : 'jpeg').';base64,'.base64_encode($tiny);
        }

        return $out;
    }

    /**
     * Resize to a definition. crop: fill the box exactly, cutting around the
     * focal point; contain: fit inside, never enlarged; fill: exact size.
     *
     * @param  array{0: float, 1: float}  $focal
     */
    public function fit(ImageInterface $image, ?int $width, ?int $height, string $fit, array $focal = [0.5, 0.5]): ImageInterface
    {
        if ($width === null && $height === null) {
            return $image;
        }

        if ($fit === 'fill' && $width !== null && $height !== null) {
            return $image->resize($width, $height);
        }

        if ($fit !== 'crop' || $width === null || $height === null) {
            return $image->scaleDown($width, $height);
        }

        // Enlarges an image smaller than the box, so the output size is exact.
        $scale = max($width / $image->width(), $height / $image->height());
        $scaledW = max($width, (int) round($image->width() * $scale));
        $scaledH = max($height, (int) round($image->height() * $scale));
        $image->resize($scaledW, $scaledH);

        $x = (int) round(min(max($focal[0] * $scaledW - $width / 2, 0), $scaledW - $width));
        $y = (int) round(min(max($focal[1] * $scaledH - $height / 2, 0), $scaledH - $height));

        return $image->crop($width, $height, $x, $y);
    }

    /**
     * A named crop of one image, made in the editor: the box as fractions of
     * the original, the output size, and the result stored as a file.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $box
     */
    public function curate(Model $media, string $name, array $box, ?int $width, ?int $height, ?string $format = null): void
    {
        $name = (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($name));

        if ($name === '' || ! MediaLibrary::hasColumn('curations')) {
            return;
        }

        $box = array_map(fn ($v): float => max(0.0, min(1.0, (float) $v)), $box + ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]);
        $curations = self::curations($media);
        $curations[$name] = ['x' => $box['x'], 'y' => $box['y'], 'w' => $box['w'], 'h' => $box['h'], 'width' => $width, 'height' => $height, 'format' => $format];
        $curations[$name]['path'] = $this->renderCuration($media, $name, $curations[$name]);

        $media->forceFill(['curations' => $curations])->saveQuietly();
    }

    public function forgetCuration(Model $media, string $name): void
    {
        $curations = self::curations($media);

        if (isset($curations[$name]['path'])) {
            Storage::disk((string) $media->getAttribute('disk'))->delete($curations[$name]['path']);
        }

        unset($curations[$name]);
        $media->forceFill(['curations' => $curations === [] ? null : $curations])->saveQuietly();
    }

    /** After the file changed, every crop is cut again from the new pixels. */
    private function regenerateCurations(Model $media): void
    {
        $curations = self::curations($media);

        if ($curations === [] || ! MediaLibrary::isEditable($media)) {
            return;
        }

        foreach ($curations as $name => $curation) {
            try {
                $curations[$name]['path'] = $this->renderCuration($media, (string) $name, $curation);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $media->forceFill(['curations' => $curations])->saveQuietly();
    }

    /** @param  array<string, mixed>  $curation */
    private function renderCuration(Model $media, string $name, array $curation): string
    {
        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $image = $this->images->manager()->decodeBinary((string) $disk->get(MediaLibrary::path($media)));

        $w = max(1, (int) round($curation['w'] * $image->width()));
        $h = max(1, (int) round($curation['h'] * $image->height()));
        $image->crop($w, $h, (int) round($curation['x'] * $image->width()), (int) round($curation['y'] * $image->height()));

        if (! empty($curation['width']) || ! empty($curation['height'])) {
            $image = $this->fit($image, $curation['width'] ? (int) $curation['width'] : null, $curation['height'] ? (int) $curation['height'] : null, ! empty($curation['width']) && ! empty($curation['height']) ? 'fill' : 'contain');
        }

        $format = in_array($curation['format'] ?? null, $this->images->availableFormats(), true) ? (string) $curation['format'] : (string) config('media-library.responsive.formats.0', 'webp');
        $path = $this->directory($media).'/curation-'.$name.'.'.($format === 'jpeg' ? 'jpg' : $format);
        $disk->put($path, $this->images->encodeImage($image, $format, (int) config('media-library.processing.quality', 82)), $this->visibility($media));

        return $path;
    }

    /** A poster the browser rendered (first page of a PDF, a video frame). */
    public function storePoster(Model $media, string $binary): void
    {
        [$width] = $this->images->dimensions($binary);

        if ($width === 0 || strlen($binary) > 5 * 1024 * 1024) {
            return;
        }

        $jpeg = $this->images->encodeImage($this->images->manager()->decodeBinary($binary), 'jpeg', 85);
        $path = $this->directory($media).'/poster.jpg';
        Storage::disk((string) $media->getAttribute('disk'))->put($path, $jpeg, $this->visibility($media));

        $conversions = self::stored($media);
        $conversions['poster'] = ['path' => $path, 'size' => strlen($jpeg)];
        $media->forceFill(['conversions' => $conversions])->saveQuietly();

        $this->generate($media);
    }

    /** Delete every derived file. */
    public function purge(Model $media, bool $keepPoster = false): void
    {
        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $directory = $this->directory($media);

        if (! $keepPoster) {
            $disk->deleteDirectory($directory);

            return;
        }

        foreach ($disk->files($directory) as $file) {
            if (! str_ends_with($file, '/poster.jpg') && ! str_contains($file, '/curation-')) {
                $disk->delete($file);
            }
        }
    }

    public function directory(Model $media): string
    {
        // One place for every file's derived files (a disk source keeps them out of its directories).
        if (is_string($derived = config('media-library.derived_directory')) && $derived !== '') {
            return trim($derived, '/').'/'.($media->getAttribute('uuid') ?: $media->getKey());
        }

        $directory = trim((string) $media->getAttribute('directory'), '/');
        $stem = pathinfo((string) $media->getAttribute('filename'), PATHINFO_FILENAME);

        return ($directory !== '' ? $directory.'/' : '').'conversions/'.($media->getAttribute('uuid') ?: $stem);
    }

    private function visibility(Model $media): string
    {
        return MediaLibrary::isPrivate($media) ? 'private' : 'public';
    }

    // ------------------------------------------------------------------
    // Posters
    // ------------------------------------------------------------------

    /** @return array{0: string|null, 1: float|null} the frame as JPEG, and the duration */
    private function videoPoster(Model $media): array
    {
        $ffmpeg = (string) config('media-library.ffmpeg.ffmpeg', 'ffmpeg');

        if ($ffmpeg === '' || ! config('media-library.ffmpeg.enabled', true)) {
            return [null, null];
        }

        return $this->withLocalCopy($media, function (string $path) use ($ffmpeg): array {
            $duration = null;
            $probe = Process::timeout(60)->run([(string) config('media-library.ffmpeg.ffprobe', 'ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $path]);

            if ($probe->successful() && is_numeric(trim($probe->output()))) {
                $duration = round((float) trim($probe->output()), 2);
            }

            $out = tempnam(sys_get_temp_dir(), 'mlpost').'.jpg';
            $at = $duration !== null && $duration < 2 ? '0' : '1';
            $result = Process::timeout(120)->run([$ffmpeg, '-y', '-ss', $at, '-i', $path, '-frames:v', '1', '-q:v', '3', $out]);
            $poster = $result->successful() && is_file($out) ? (string) file_get_contents($out) : null;
            @unlink($out);

            return [$poster ?: null, $duration];
        }) ?? [null, null];
    }

    private function probeDuration(Model $media): ?float
    {
        if (! config('media-library.ffmpeg.enabled', true)) {
            return null;
        }

        return $this->withLocalCopy($media, function (string $path): ?float {
            $probe = Process::timeout(60)->run([(string) config('media-library.ffmpeg.ffprobe', 'ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $path]);

            return $probe->successful() && is_numeric(trim($probe->output())) ? round((float) trim($probe->output()), 2) : null;
        });
    }

    private function pdfPoster(Model $media): ?string
    {
        if (! extension_loaded('imagick')) {
            return null; // the browser sends one instead (pdf.js), see storePoster()
        }

        return $this->withLocalCopy($media, function (string $path): ?string {
            try {
                $imagick = new \Imagick;
                $imagick->setResolution(110, 110);
                $imagick->readImage($path.'[0]');
                $imagick->setImageBackgroundColor('white');
                $imagick = $imagick->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                $imagick->setImageFormat('jpeg');

                return $imagick->getImageBlob();
            } catch (Throwable) {
                return null; // no Ghostscript: the browser's poster is used
            }
        });
    }

    private function countPdfPages(Model $media): void
    {
        if (! MediaLibrary::hasColumn('custom_properties')) {
            return;
        }

        $content = (string) Storage::disk((string) $media->getAttribute('disk'))->get(MediaLibrary::path($media));
        $pages = preg_match_all('/\/Type\s*\/Page(?!s)/', $content);

        if ($pages > 0) {
            $props = (array) ($media->getAttribute('custom_properties') ?? []);
            $props['pages'] = $pages;
            $media->forceFill(['custom_properties' => $props]);
        }
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T|null
     */
    private function withLocalCopy(Model $media, callable $callback): mixed
    {
        $disk = Storage::disk((string) $media->getAttribute('disk'));
        $path = MediaLibrary::path($media);

        try {
            return $callback($disk->path($path));
        } catch (Throwable) {
            // Not a local disk (S3…): work on a temporary copy.
        }

        $temp = tempnam(sys_get_temp_dir(), 'mlsrc').'.'.$media->getAttribute('extension');

        try {
            $stream = $disk->readStream($path);
            file_put_contents($temp, $stream);

            return $callback($temp);
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($temp);
        }
    }
}
