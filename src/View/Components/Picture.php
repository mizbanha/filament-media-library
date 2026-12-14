<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\View\Components;

use Illuminate\Contracts\View\View;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\Conversions;

/**
 * <picture> with one <source> per responsive format (AVIF, WebP…) and the
 * original as the fallback <img>: browsers take the best format they read.
 *
 *   <x-media-library::picture :media="$id" sizes="100vw" class="w-full" />
 */
class Picture extends Image
{
    /** @return array<string, string> MIME type → srcset */
    public function sources(): array
    {
        $out = [];

        foreach (Conversions::responsiveFormats($this->record) as $format) {
            $out['image/'.$format] = MediaLibrary::srcset($this->record, $format);
        }

        return array_filter($out);
    }

    public function render(): View
    {
        return view('media-library::components.picture');
    }
}
