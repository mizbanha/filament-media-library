<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Direct-to-bucket uploads for S3 and compatible stores (MinIO, R2, Arvan…):
 * the browser sends parts straight to the bucket through presigned URLs, so a
 * large video never passes through the application server. The server only
 * starts the upload, signs parts and completes it.
 *
 * The object lands under `{directory}/.incoming/` and is then taken in by
 * Ingest like any upload (downloaded for checks and image processing, then
 * removed). Needs league/flysystem-aws-s3-v3, `uploads.s3_direct` on, and CORS
 * on the bucket allowing PUT from the panel's origin and exposing ETag.
 */
final class S3Multipart
{
    public static function available(): bool
    {
        if (! config('media-library.uploads.s3_direct', false)) {
            return false;
        }

        $disk = (string) config('media-library.disk', 'public');

        return config("filesystems.disks.{$disk}.driver") === 's3'
            && method_exists(Storage::disk($disk), 'getClient');
    }

    /** @return array{key: string, uploadId: string} */
    public function initiate(string $name, string $type): array
    {
        $key = $this->prefix().'.incoming/'.Str::uuid()->toString().'-'.Str::slug(pathinfo($name, PATHINFO_FILENAME)).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));

        $result = $this->client()->createMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $this->root().$key,
            'ContentType' => $type ?: 'application/octet-stream',
        ]);

        return ['key' => $key, 'uploadId' => (string) $result['UploadId']];
    }

    /**
     * @param  list<int>  $parts
     * @return array<int, string> part number → presigned PUT URL
     */
    public function sign(string $key, string $uploadId, array $parts): array
    {
        $this->assertIncoming($key);
        $client = $this->client();
        $urls = [];

        foreach (array_slice($parts, 0, 100) as $part) {
            $command = $client->getCommand('UploadPart', [
                'Bucket' => $this->bucket(),
                'Key' => $this->root().$key,
                'UploadId' => $uploadId,
                'PartNumber' => (int) $part,
            ]);

            $urls[(int) $part] = (string) $client->createPresignedRequest($command, '+30 minutes')->getUri();
        }

        return $urls;
    }

    /**
     * @param  list<array{PartNumber: int, ETag: string}>  $parts
     */
    public function complete(string $key, string $uploadId, array $parts, string $name): UploadedFile
    {
        $this->assertIncoming($key);

        $this->client()->completeMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $this->root().$key,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => array_map(fn (array $p): array => ['PartNumber' => (int) $p['PartNumber'], 'ETag' => (string) $p['ETag']], $parts)],
        ]);

        $disk = Storage::disk((string) config('media-library.disk'));
        $temp = tempnam(sys_get_temp_dir(), 'mls3');
        file_put_contents((string) $temp, $disk->readStream($key));
        $disk->delete($key);

        return new UploadedFile((string) $temp, $name, null, null, true);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->assertIncoming($key);
        $this->client()->abortMultipartUpload(['Bucket' => $this->bucket(), 'Key' => $this->root().$key, 'UploadId' => $uploadId]);
    }

    private function assertIncoming(string $key): void
    {
        if (! str_starts_with($key, $this->prefix().'.incoming/') || str_contains($key, '..')) {
            throw new RuntimeException('Not an incoming upload.');
        }
    }

    private function prefix(): string
    {
        $directory = trim((string) config('media-library.directory', 'media'), '/');

        return (string) preg_replace('/\{[^}]+\}/', 'x', $directory === '' ? '' : $directory.'/');
    }

    private function client(): mixed
    {
        return Storage::disk((string) config('media-library.disk'))->getClient();
    }

    private function bucket(): string
    {
        return (string) config('filesystems.disks.'.config('media-library.disk').'.bucket');
    }

    private function root(): string
    {
        $root = trim((string) config('filesystems.disks.'.config('media-library.disk').'.root', ''), '/');

        return $root === '' ? '' : $root.'/';
    }
}
