<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Intervention\Image\Alignment;
use Intervention\Image\Direction;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;
use Throwable;

/**
 * Everything the library does to image pixels: the upload pipeline
 * (optimise → watermark → encode) and the editor's operations.
 *
 * Driven by `media-library.processing` / `.watermark`; per-upload choices only
 * count where config allows them (see options()).
 */
class ImageProcessor
{
    /** Formats the storage-format option may name, besides 'original' and 'keep'. */
    public const FORMATS = ['webp', 'avif', 'jpeg', 'png'];

    private const RASTER = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/bmp', 'image/gif'];

    private ?ImageManager $manager = null;

    // ------------------------------------------------------------------
    // Options
    // ------------------------------------------------------------------

    /**
     * The settings for one upload: config, with whatever of $requested the
     * config lets the person uploading change.
     *
     * @param  array<string, mixed>  $requested
     * @return array{optimize: bool, format: string, quality: int, watermark: bool}
     */
    public function options(array $requested = []): array
    {
        $format = strtolower((string) config('media-library.processing.format', 'webp'));
        $format = $format === 'jpg' ? 'jpeg' : $format;

        $options = [
            'optimize' => (bool) config('media-library.processing.optimize', true),
            // A format the driver cannot write falls back to re-encoding as-is.
            'format' => in_array($format, ['original', 'keep', ...$this->availableFormats()], true) ? $format : 'keep',
            'quality' => $this->clampQuality(config('media-library.processing.quality', 82)),
            'watermark' => $this->watermarkConfigured(),
        ];

        if (config('media-library.processing.allow_override', true)) {
            if (array_key_exists('optimize', $requested)) {
                $options['optimize'] = (bool) $requested['optimize'];
            }

            if (in_array($requested['format'] ?? null, ['original', 'keep', ...$this->availableFormats()], true)) {
                $options['format'] = (string) $requested['format'];
            }

            if (isset($requested['quality']) && is_numeric($requested['quality'])) {
                $options['quality'] = $this->clampQuality($requested['quality']);
            }
        }

        if (array_key_exists('watermark', $requested)
            && config('media-library.watermark.allow_override', true)
            && $this->hasWatermark()) {
            $options['watermark'] = (bool) $requested['watermark'];
        }

        return $options;
    }

    /** @return list<string> */
    public function availableFormats(): array
    {
        try {
            $driver = $this->manager()->driver;
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(self::FORMATS, fn (string $format): bool => $driver->supports($format)));
    }

    public function enabled(): bool
    {
        return (bool) config('media-library.processing.enabled', true) && class_exists(ImageManager::class);
    }

    public function watermarkConfigured(): bool
    {
        return (bool) config('media-library.watermark.enabled', false) && $this->hasWatermark();
    }

    /** A logo file, or a text (`watermark.text`) to stamp instead. */
    public function hasWatermark(): bool
    {
        return $this->watermarkImage() !== null || filled(config('media-library.watermark.text'));
    }

    /** The configured watermark file, when it exists. */
    public function watermarkImage(): ?string
    {
        $image = config('media-library.watermark.image');

        if (is_callable($image)) {
            $image = $image();
        }

        return is_string($image) && $image !== '' && is_file($image) ? $image : null;
    }

    // ------------------------------------------------------------------
    // Upload pipeline
    // ------------------------------------------------------------------

    /**
     * The file to hand to the storer: the upload itself when there is nothing
     * to do, otherwise a processed temporary copy (the caller deletes it).
     *
     * @param  array<string, mixed>  $requested
     */
    public function process(UploadedFile $file, array $requested = []): UploadedFile
    {
        $options = $this->options($requested);
        $mime = (string) $file->getMimeType();

        if (! $this->enabled()
            || $options['format'] === 'original'
            || ! in_array($mime, self::RASTER, true)
            || in_array($mime, (array) config('media-library.processing.skip', []), true)) {
            return $file;
        }

        if (! $options['optimize'] && ! $options['watermark'] && $options['format'] === 'keep') {
            return $file;
        }

        $image = $this->manager()->decodePath((string) $file->getRealPath());

        if ($options['optimize']) {
            $image->scaleDown(
                $this->positiveOrNull(config('media-library.processing.max_width')),
                $this->positiveOrNull(config('media-library.processing.max_height')),
            );
        }

        if ($options['watermark']) {
            $this->applyWatermark($image);
        }

        $extension = $options['format'] === 'keep' ? $this->extensionFor($mime) : $options['format'];
        $binary = $this->encodeImage($image, $extension, $options['quality'], $options['optimize']);

        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.'.$this->fileExtension($extension);

        return $this->temporaryUpload($binary, $name);
    }

    public function applyWatermark(ImageInterface $image): void
    {
        $path = $this->watermarkImage();
        $min = (int) config('media-library.watermark.min_size', 400);

        if ($image->width() < $min || $image->height() < $min) {
            return;
        }

        if ($path === null) {
            $this->applyTextWatermark($image);

            return;
        }

        $mark = $this->manager()->decodePath($path);
        $width = max(1, (int) round($image->width() * $this->percent('watermark.width', 18) / 100));
        $mark->scale(width: min($width, $mark->width()));

        $margin = (int) round($image->width() * $this->percent('watermark.margin', 3) / 100);
        $position = Alignment::tryFrom((string) config('media-library.watermark.position', 'bottom-right')) ?? Alignment::BOTTOM_RIGHT;

        $image->insert($mark, $margin, $margin, $position, $this->percent('watermark.opacity', 70) / 100);
    }

    /**
     * `watermark.text` at the configured position, sized to `watermark.width`
     * percent of the image. Uses `watermark.font` (a TTF/OTF path); without one
     * the driver's built-in font is used, which only suits short Latin text.
     */
    private function applyTextWatermark(ImageInterface $image): void
    {
        $text = (string) config('media-library.watermark.text', '');

        if ($text === '') {
            return;
        }

        $font = config('media-library.watermark.font');
        $size = max(10, (int) round($image->width() * $this->percent('watermark.width', 18) / 100 / max(4, mb_strlen($text)) * 1.8));
        $margin = (int) round($image->width() * $this->percent('watermark.margin', 3) / 100);
        $position = (string) config('media-library.watermark.position', 'bottom-right');
        $opacity = $this->percent('watermark.opacity', 70) / 100;

        [$vertical, $horizontal] = str_contains($position, '-') ? explode('-', $position) : (in_array($position, ['top', 'bottom'], true) ? [$position, 'center'] : ['middle', $position === 'center' ? 'center' : $position]);
        $x = match ($horizontal) {
            'left' => $margin, 'right' => $image->width() - $margin, default => (int) ($image->width() / 2)
        };
        $y = match ($vertical) {
            'top' => $margin, 'bottom' => $image->height() - $margin, default => (int) ($image->height() / 2)
        };

        $image->text($text, $x, $y, function ($f) use ($font, $size, $horizontal, $vertical, $opacity): void {
            if (is_string($font) && is_file($font)) {
                $f->filename($font);
            }

            $f->size($size);
            $f->color(sprintf('rgba(255, 255, 255, %.2f)', $opacity));
            $f->stroke(sprintf('rgba(0, 0, 0, %.2f)', $opacity * 0.6), 1);
            $f->align($horizontal === 'center' ? 'center' : $horizontal);
            $f->valign($vertical === 'middle' ? 'middle' : $vertical);
        });
    }

    // ------------------------------------------------------------------
    // Editor
    // ------------------------------------------------------------------

    /**
     * Apply the editor's operations, in a fixed order: geometry (rotate, flip,
     * crop), then light (brightness, contrast, gamma, grayscale) — the order
     * the browser preview uses too, so what was seen is what is saved.
     *
     * @param  array<string, mixed>  $ops
     */
    public function edit(string $binary, string $mime, array $ops): string
    {
        $image = $this->manager()->decodeBinary($binary);

        $rotate = (int) ($ops['rotate'] ?? 0);
        if (in_array($rotate, [90, 180, 270], true)) {
            $image->rotate($rotate);
        }

        if (! empty($ops['flipX'])) {
            $image->flip(Direction::HORIZONTAL);
        }

        if (! empty($ops['flipY'])) {
            $image->flip(Direction::VERTICAL);
        }

        // The crop arrives as fractions of the (rotated) image.
        if (is_array($ops['crop'] ?? null)) {
            $c = array_map(fn ($v): float => max(0.0, min(1.0, (float) $v)), $ops['crop'] + ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]);
            $w = (int) round($c['w'] * $image->width());
            $h = (int) round($c['h'] * $image->height());

            if ($w >= 1 && $h >= 1 && ($w < $image->width() || $h < $image->height())) {
                $image->crop($w, $h, (int) round($c['x'] * $image->width()), (int) round($c['y'] * $image->height()));
            }
        }

        $brightness = $this->clamp($ops['brightness'] ?? 0, -100, 100);
        if ($brightness !== 0) {
            $image->brightness($brightness);
        }

        $contrast = $this->clamp($ops['contrast'] ?? 0, -100, 100);
        if ($contrast !== 0) {
            $image->contrast($contrast);
        }

        $gamma = max(0.2, min(3.0, (float) ($ops['gamma'] ?? 1)));
        if (abs($gamma - 1.0) > 0.001) {
            $image->gamma($gamma);
        }

        if (! empty($ops['grayscale'])) {
            $image->grayscale();
        }

        return $this->encodeImage($image, $this->extensionFor($mime), $this->clampQuality(config('media-library.processing.quality', 82)), false);
    }

    /** @return array{0: int, 1: int} */
    public function dimensions(string $binary): array
    {
        $size = @getimagesizefromstring($binary);

        return $size === false ? [0, 0] : [(int) $size[0], (int) $size[1]];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public function manager(): ImageManager
    {
        if ($this->manager !== null) {
            return $this->manager;
        }

        $driver = match (config('media-library.processing.driver')) {
            'gd' => GdDriver::class,
            'imagick' => ImagickDriver::class,
            default => extension_loaded('imagick') ? ImagickDriver::class : GdDriver::class,
        };

        return $this->manager = new ImageManager($driver);
    }

    public function encodeImage(ImageInterface $image, string $extension, int $quality, bool $strip = true): string
    {
        // Only the lossy encoders take a quality (PNG, GIF and BMP reject one).
        $options = in_array($extension, ['jpeg', 'webp', 'avif'], true) ? ['quality' => $quality, 'strip' => $strip] : [];

        return $image->encodeUsingFileExtension($extension, ...$options)->toString();
    }

    private function extensionFor(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            'image/gif' => 'gif',
            'image/bmp' => 'bmp',
            default => 'jpeg',
        };
    }

    private function fileExtension(string $format): string
    {
        return $format === 'jpeg' ? 'jpg' : $format;
    }

    private function temporaryUpload(string $binary, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'mlib');

        if ($path === false || file_put_contents($path, $binary) === false) {
            throw new RuntimeException('Could not write the processed image to a temporary file.');
        }

        return new UploadedFile($path, $name, null, null, true);
    }

    private function clampQuality(mixed $quality): int
    {
        return $this->clamp($quality, 1, 100);
    }

    private function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    private function percent(string $key, float $default): float
    {
        return max(0.0, min(100.0, (float) config('media-library.'.$key, $default)));
    }

    private function positiveOrNull(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
