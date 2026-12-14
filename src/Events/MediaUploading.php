<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Http\UploadedFile;

/**
 * Fired before an upload is stored, after the built-in security checks. A
 * listener refuses the file by calling reject() — it is then never stored and
 * the person uploading sees the reason.
 */
final class MediaUploading
{
    use Dispatchable;

    public ?string $rejection = null;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly UploadedFile $file,
        public readonly ?int $userId,
        public readonly ?int $folderId,
        public readonly array $meta = [],
    ) {}

    public function reject(string $reason): void
    {
        $this->rejection = $reason;
    }
}
