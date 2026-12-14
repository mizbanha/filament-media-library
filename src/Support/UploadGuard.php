<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Mizbanha\FilamentMediaLibrary\Contracts\VirusScanner;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;
use ZipArchive;

/**
 * Every check an upload passes before anything is stored, each switchable in
 * `media-library.security`. check() returns null when the file may go on, or
 * the message to show; a rejected file never reaches the disk.
 */
final class UploadGuard
{
    /** Extensions never stored, nor hidden inside a name like "photo.php.jpg": the server would run them or the browser render them. */
    public const EXECUTABLE = ['phps', 'svgz', 'hta', 'xsl', 'xslt', 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'scr', 'msi', 'dll', 'vbs', 'js', 'mjs', 'jar', 'htaccess', 'html', 'htm', 'shtml', 'xhtml'];

    private const MACRO_EXTENSIONS = ['docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'pptm', 'potm', 'ppam', 'ppsm', 'sldm'];

    /**
     * @param  list<string>|null  $acceptedTypes  a field's own limit, inside the library's
     */
    public function check(UploadedFile $file, ?int $userId, ?array $acceptedTypes = null): ?string
    {
        $name = (string) $file->getClientOriginalName();
        $mime = (string) $file->getMimeType();
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        $path = (string) $file->getRealPath();

        // Always on: accepts() passes on MIME *or* extension, so "shell.php" with GIF bytes would get through.
        if (self::isExecutable($extension)) {
            return trans('media-library::media-library.invalid_type');
        }

        if (! MediaLibrary::accepts($mime, $extension) || ($acceptedTypes !== null && ! MediaLibrary::accepts($mime, $extension, $acceptedTypes))) {
            return trans('media-library::media-library.invalid_type');
        }

        if ($file->getSize() > MediaLibrary::maxSizeKb() * 1024) {
            return trans('media-library::media-library.too_large', ['max' => MediaLibrary::maxSizeKb()]);
        }

        if ($this->on('block_double_extensions') && $this->hasHiddenExecutable($name)) {
            return trans('media-library::media-library.security.double_extension');
        }

        if ($this->on('max_pixels') && str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml') {
            $size = @getimagesize($path);
            $max = (int) config('media-library.security.max_pixels');

            if ($size !== false && $max < $size[0] * $size[1]) {
                return trans('media-library::media-library.security.too_many_pixels', ['max' => round($max / 1_000_000)]);
            }
        }

        if ($this->on('block_macros') && $this->hasMacros($path, $extension)) {
            return trans('media-library::media-library.security.macros');
        }

        if ($this->on('zip_bomb') && MediaLibrary::kind($mime) === 'archive' && $this->isZipBomb($path)) {
            return trans('media-library::media-library.security.zip_bomb');
        }

        if ($userId !== null && ($limit = (int) config('media-library.security.uploads_per_minute', 0)) > 0) {
            if (RateLimiter::tooManyAttempts('media-library-upload:'.$userId, $limit)) {
                return trans('media-library::media-library.security.rate_limited');
            }

            RateLimiter::hit('media-library-upload:'.$userId, 60);
        }

        if (($quota = $this->quotaExceeded((int) $file->getSize(), $userId)) !== null) {
            return $quota;
        }

        return $this->scan($path);
    }

    /** An SVG made safe to serve, written back over the upload. */
    public function sanitizeSvg(UploadedFile $file): ?string
    {
        if (! $this->on('sanitize_svg') || $file->getMimeType() !== 'image/svg+xml') {
            return null;
        }

        $clean = SvgSanitizer::clean((string) file_get_contents((string) $file->getRealPath()));

        if ($clean === null) {
            return trans('media-library::media-library.invalid_type');
        }

        file_put_contents((string) $file->getRealPath(), $clean);

        return null;
    }

    public static function isExecutable(string $extension): bool
    {
        return in_array(strtolower(rtrim(trim($extension), '.')), self::EXECUTABLE, true);
    }

    private function on(string $key): bool
    {
        return (bool) config('media-library.security.'.$key, false);
    }

    private function hasHiddenExecutable(string $name): bool
    {
        $parts = explode('.', strtolower($name));
        array_shift($parts); // the name itself
        array_pop($parts);   // the real extension, already checked against accepted types

        return array_intersect($parts, self::EXECUTABLE) !== [];
    }

    private function hasMacros(string $path, string $extension): bool
    {
        if (in_array($extension, self::MACRO_EXTENSIONS, true)) {
            return true;
        }

        // Office Open XML (docx, xlsx, pptx…) is a zip; macros live in vbaProject.bin.
        if (in_array($extension, ['docx', 'xlsx', 'pptx', 'dotx', 'xltx', 'potx'], true) && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;

            if ($zip->open($path) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    if (str_ends_with(strtolower((string) $zip->getNameIndex($i)), 'vbaproject.bin')) {
                        $zip->close();

                        return true;
                    }
                }

                $zip->close();
            }
        }

        // Legacy binary Office files keep macros in a "_VBA_PROJECT" stream.
        if (in_array($extension, ['doc', 'xls', 'ppt', 'dot', 'xlt'], true)) {
            $handle = fopen($path, 'rb');

            while ($handle !== false && ! feof($handle)) {
                $chunk = (string) fread($handle, 1 << 20);

                if (str_contains($chunk, "_\0V\0B\0A\0_\0P\0R\0O\0J\0E\0C\0T") || str_contains($chunk, '_VBA_PROJECT')) {
                    fclose($handle);

                    return true;
                }
            }

            if ($handle !== false) {
                fclose($handle);
            }
        }

        return false;
    }

    /** Too many entries, too much unpacked, or packed suspiciously tight. */
    private function isZipBomb(string $path): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return false;
        }

        $entries = $zip->numFiles;
        $unpacked = 0;
        $packed = 0;

        for ($i = 0; $i < $entries; $i++) {
            $stat = $zip->statIndex($i);
            $unpacked += (int) ($stat['size'] ?? 0);
            $packed += (int) ($stat['comp_size'] ?? 0);
            $nested = strtolower((string) ($stat['name'] ?? ''));

            // A zip inside a zip is the classic way to multiply the ratio.
            if (preg_match('/\.(zip|gz|7z|rar|tar)$/', $nested) === 1 && (int) ($stat['size'] ?? 0) > 0 && (int) ($stat['comp_size'] ?? 1) > 0
                && ($stat['size'] / max(1, $stat['comp_size'])) > 50) {
                $zip->close();

                return true;
            }
        }

        $zip->close();

        return $entries > (int) config('media-library.security.zip_max_entries', 10000)
            || $unpacked > (int) config('media-library.security.zip_max_unpacked_mb', 1024) * 1024 * 1024
            || ($packed > 0 && $unpacked / $packed > (int) config('media-library.security.zip_max_ratio', 100));
    }

    private function quotaExceeded(int $size, ?int $userId): ?string
    {
        $perUser = (int) config('media-library.security.quota_per_user_mb', 0);
        $perTenant = (int) config('media-library.security.quota_per_tenant_mb', 0);

        if ($perUser > 0 && $userId !== null
            && (int) MediaLibrary::query()->where('created_by', $userId)->sum('size_bytes') + $size > $perUser * 1024 * 1024) {
            return trans('media-library::media-library.security.quota', ['max' => $perUser]);
        }

        if ($perTenant > 0 && MediaLibrary::tenancyEnabled()
            && (int) MediaLibrary::query()->sum('size_bytes') + $size > $perTenant * 1024 * 1024) {
            return trans('media-library::media-library.security.quota', ['max' => $perTenant]);
        }

        return null;
    }

    private function scan(string $path): ?string
    {
        $scanner = config('media-library.security.scanner');

        if (! is_string($scanner) || $scanner === '') {
            return null;
        }

        try {
            /** @var VirusScanner $instance */
            $instance = app($scanner);
            $found = $instance->scan($path);
        } catch (Throwable $e) {
            report($e);

            return config('media-library.security.scanner_fail_closed', true)
                ? trans('media-library::media-library.security.scanner_down')
                : null;
        }

        return $found === null ? null : trans('media-library::media-library.security.infected', ['name' => $found]);
    }
}
