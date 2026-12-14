<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use RuntimeException;

/** An upload refused before anything was stored; the message is for the person uploading. */
final class UploadRejected extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $duplicateOf = null)
    {
        parent::__construct($message);
    }
}
