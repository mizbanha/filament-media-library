# On the website (Blade)

```blade
{{-- Responsive <img>: srcset, sizes, width/height, alt in the page's language, lazy, blurred placeholder --}}
<x-media-library::image :media="$post->cover_id" sizes="(min-width: 1024px) 50vw, 100vw" class="rounded-xl" />

{{-- A fixed size or a hand-framed crop --}}
<x-media-library::image :media="$post->cover_id" conversion="medium" />
<x-media-library::image :media="$post->cover_id" curation="og" />

{{-- <picture> with AVIF / WebP sources; above the fold: not lazy --}}
<x-media-library::picture :media="$hero" :lazy="false" figure />

{{-- Files --}}
<x-media-library::file :media="$doc->file_id" />           {{-- download link with type and size --}}
<x-media-library::file :media="$lesson->video_id" player /> {{-- <video> with poster and captions --}}

{{-- A gallery with a lightbox (keyboard, swipe, RTL-aware, no dependencies) --}}
<x-media-library::gallery :media="$product->getMedia('gallery')" columns="4" />
```

`:media` takes a record or an id; a missing file renders nothing.

From PHP:

```php
MediaLibrary::url($media);                      // original (signed when private)
MediaLibrary::conversionUrl($media, 'large');   // a size, a crop or the poster
MediaLibrary::srcset($media);                   // "… 320w, … 640w, …"
MediaLibrary::renderUrl($media, ['w' => 800, 'h' => 450, 'fit' => 'crop', 'fm' => 'avif']);
```
