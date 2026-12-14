<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Validation\ValidationException;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/** One named collection on a HasMediaLibrary model: what it accepts and how much. */
final class MediaCollection
{
    private bool $single = false;

    /** @var list<string>|null */
    private ?array $accepts = null;

    private ?int $max = null;

    private ?string $fallbackUrl = null;

    /** @var array<string, array{width?: int, height?: int, fit?: string, format?: string}> */
    private array $conversions = [];

    public function __construct(public readonly string $name) {}

    public function single(): self
    {
        $this->single = true;

        return $this;
    }

    public function accepts(string ...$types): self
    {
        $this->accepts = $types;

        return $this;
    }

    public function max(int $count): self
    {
        $this->max = $count;

        return $this;
    }

    public function fallbackUrl(string $url): self
    {
        $this->fallbackUrl = $url;

        return $this;
    }

    /** A size only this collection needs, rendered on the fly (signed, cached). */
    public function conversion(string $name, ?int $width = null, ?int $height = null, string $fit = 'crop', ?string $format = null): self
    {
        $this->conversions[$name] = array_filter(['width' => $width, 'height' => $height, 'fit' => $fit, 'format' => $format]);

        return $this;
    }

    public function isSingle(): bool
    {
        return $this->single;
    }

    /** @return list<string>|null */
    public function getAccepts(): ?array
    {
        return $this->accepts;
    }

    public function getMax(): ?int
    {
        return $this->single ? 1 : $this->max;
    }

    public function getFallbackUrl(): ?string
    {
        return $this->fallbackUrl;
    }

    /** @return array<string, array{width?: int, height?: int, fit?: string, format?: string}> */
    public function getConversions(): array
    {
        return $this->conversions;
    }

    public function assertAccepts(int $mediaId, int $position): void
    {
        if (($max = $this->getMax()) !== null && $position > $max) {
            throw ValidationException::withMessages([$this->name => trans('media-library::media-library.errors.too_many', ['max' => $max])]);
        }

        if ($this->accepts === null) {
            return;
        }

        $media = MediaLibrary::query()->find($mediaId);

        if ($media === null || ! MediaLibrary::accepts((string) $media->getAttribute('mime_type'), (string) $media->getAttribute('extension'), $this->accepts)) {
            throw ValidationException::withMessages([$this->name => trans('media-library::media-library.invalid_type')]);
        }
    }
}
