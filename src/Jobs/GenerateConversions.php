<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;
use Mizbanha\FilamentMediaLibrary\Support\Sources;

/** Builds a file's thumbnails, responsive sizes and poster off the request. */
final class GenerateConversions implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public readonly int $mediaId, public readonly ?string $source = null) {}

    public function handle(Conversions $conversions): void
    {
        Sources::using(Sources::exists($this->source) ? $this->source : null, function () use ($conversions): void {
            // No tenant in a queue worker: look the record up unscoped.
            $media = MediaLibrary::model()::query()->find($this->mediaId);

            if ($media !== null) {
                $conversions->generate($media);
            }
        });
    }
}
