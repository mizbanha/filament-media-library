<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Contracts;

/**
 * Scans an uploaded file before it is stored. Return null when the file is
 * clean, or the name of what was found. Throw when the scanner itself cannot
 * run: with `security.scanner_fail_closed` the upload is then refused.
 */
interface VirusScanner
{
    public function scan(string $path): ?string;
}
