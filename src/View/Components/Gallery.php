<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * A grid of images that opens a lightbox (keyboard and swipe, no library):
 *
 *   <x-media-library::gallery :media="$product->getMedia('gallery')" columns="4" />
 *   <x-media-library::gallery :media="[3, 8, 12]" />
 */
class Gallery extends Component
{
    /** @var list<Model> */
    public array $items;

    public string $id;

    /** @param  Collection<int, Model>|list<int|Model>|null  $media */
    public function __construct(Collection|array|null $media = null, public int $columns = 3, public string $conversion = 'thumb')
    {
        $list = $media instanceof Collection ? $media->all() : (array) $media;
        $records = MediaLibrary::resolveMany(array_filter($list, fn ($entry): bool => ! $entry instanceof Model));

        $this->items = array_values(array_filter(array_map(
            fn ($entry) => $entry instanceof Model ? $entry : ($records[is_numeric($entry) ? (int) $entry : (string) $entry] ?? null),
            $list,
        ), fn ($m): bool => $m instanceof Model && MediaLibrary::isImage($m)));

        $this->id = 'mlg-'.Str::random(6);
    }

    public function shouldRender(): bool
    {
        return $this->items !== [];
    }

    /** @return list<array{thumb: string|null, full: string|null, alt: string, caption: string, srcset: string}> */
    public function slides(): array
    {
        return array_map(fn (Model $m): array => [
            'thumb' => MediaLibrary::conversionUrl($m, $this->conversion),
            'full' => MediaLibrary::conversionUrl($m, 'large') ?? MediaLibrary::url($m),
            'alt' => MediaLibrary::altText($m, app()->getLocale()) ?: (string) $m->getAttribute('alt_text'),
            'caption' => (string) $m->getAttribute('caption'),
            'srcset' => MediaLibrary::srcset($m),
        ], $this->items);
    }

    public function render(): View
    {
        return view('media-library::components.gallery');
    }
}
