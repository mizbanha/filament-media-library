<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Resumable uploads in pieces, so a file of any size gets through PHP's
 * upload_max_filesize and a dropped connection costs one piece, not the file.
 *
 * Each upload is a session: a part file that grows chunk by chunk and a small
 * JSON describing it, in storage/app/media-library-chunks (never public). The
 * browser asks for the received offset to resume — after a pause, a network
 * error or even a page reload — and sends only what is missing.
 */
final class ChunkedUploads
{
    public function directory(): string
    {
        $dir = storage_path('app/media-library-chunks');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * Start (or find) a session. The key is the browser's fingerprint of the
     * file, scoped to the user, so a reload resumes the same session.
     *
     * @return array{id: string, received: int}
     */
    public function start(int $userId, string $name, int $size, string $fingerprint): array
    {
        $id = substr(hash('sha256', $userId.'|'.$fingerprint.'|'.$size), 0, 40);
        $meta = $this->meta($id);

        if ($meta === null || (int) $meta['user'] !== $userId) {
            $limit = (int) config('media-library.security.max_open_uploads', 20);

            if ($limit > 0 && $this->openSessions($userId) >= $limit) {
                throw new RuntimeException('Too many unfinished uploads.');
            }

            file_put_contents($this->metaPath($id), json_encode(['user' => $userId, 'name' => $name, 'size' => $size, 'started' => time()]));
            file_put_contents($this->partPath($id), '');
        }

        return ['id' => $id, 'received' => $this->received($id)];
    }

    /** Append a chunk at exactly the offset the server has; returns the new offset. */
    public function append(string $id, int $userId, int $offset, string $chunk): int
    {
        $meta = $this->owned($id, $userId);
        $received = $this->received($id);

        // A retried chunk the server already has: say where it really is.
        if ($offset !== $received) {
            return $received;
        }

        if ($received + strlen($chunk) > (int) $meta['size']) {
            throw new RuntimeException('More data than the file announced.');
        }

        file_put_contents($this->partPath($id), $chunk, FILE_APPEND | LOCK_EX);
        clearstatcache(true, $this->partPath($id));

        return $this->received($id);
    }

    /** The finished file, ready for Ingest; the session is consumed. */
    public function complete(string $id, int $userId): UploadedFile
    {
        $meta = $this->owned($id, $userId);

        if ($this->received($id) !== (int) $meta['size']) {
            throw new RuntimeException('The upload is not complete.');
        }

        $path = $this->directory().'/'.$id.'-'.Str::random(6).'.'.strtolower(pathinfo((string) $meta['name'], PATHINFO_EXTENSION));
        rename($this->partPath($id), $path);
        @unlink($this->metaPath($id));

        return new UploadedFile($path, (string) $meta['name'], null, null, true);
    }

    public function cancel(string $id, int $userId): void
    {
        $this->owned($id, $userId);
        @unlink($this->partPath($id));
        @unlink($this->metaPath($id));
    }

    public function received(string $id): int
    {
        clearstatcache(true, $this->partPath($id));

        return is_file($this->partPath($id)) ? (int) filesize($this->partPath($id)) : 0;
    }

    /** Drop sessions nobody touched for `hours` (media-library:prune). */
    public function prune(int $hours = 24): int
    {
        $count = 0;

        foreach (glob($this->directory().'/*') ?: [] as $file) {
            if (filemtime($file) < time() - $hours * 3600) {
                @unlink($file);
                $count++;
            }
        }

        return $count;
    }

    private function openSessions(int $userId): int
    {
        return count(array_filter(glob($this->directory().'/*.json') ?: [], function (string $file) use ($userId): bool {
            $meta = json_decode((string) @file_get_contents($file), true);

            return is_array($meta) && (int) ($meta['user'] ?? 0) === $userId;
        }));
    }

    /** @return array<string, mixed> */
    private function owned(string $id, int $userId): array
    {
        $meta = $this->meta($id);

        if ($meta === null || (int) $meta['user'] !== $userId) {
            throw new RuntimeException('Unknown upload.');
        }

        return $meta;
    }

    /** @return array<string, mixed>|null */
    private function meta(string $id): ?array
    {
        if (preg_match('/^[a-f0-9]{40}$/', $id) !== 1 || ! is_file($this->metaPath($id))) {
            return null;
        }

        return json_decode((string) file_get_contents($this->metaPath($id)), true) ?: null;
    }

    private function metaPath(string $id): string
    {
        return $this->directory().'/'.$id.'.json';
    }

    private function partPath(string $id): string
    {
        return $this->directory().'/'.$id.'.part';
    }
}
