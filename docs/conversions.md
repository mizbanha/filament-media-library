# Conversions & responsive images

```php
'conversions' => [
    'thumb'  => ['width' => 400, 'height' => 400, 'fit' => 'crop', 'quality' => 75],
    'medium' => ['width' => 1024, 'fit' => 'contain'],
    'large'  => ['width' => 1920, 'fit' => 'contain', 'format' => 'avif'],
],
'responsive' => ['widths' => [320, 640, 960, 1280, 1920], 'formats' => ['avif', 'webp'], 'placeholder' => true],
```

Made in the background after every upload, edit, replace or focal-point change, stored next to the file and
listed on the record (no disk lookups for URLs). `fit`: `crop` fills the box around the **focal point**,
`contain` fits inside (never enlarged), `fill` is exact. The library grid, pickers and table columns use `thumb`,
so a library of thousands of photos stays fast. Videos and PDFs get a `poster` the sizes are made from.

After changing the list: `php artisan media-library:regenerate` (or `--missing`, or ids).

## Focal point

Click the image in its details panel. Every `crop` conversion, named crop and on-the-fly crop keeps that point in
frame.

## Named crops (curations)

```php
'editor' => ['curations' => [
    'og' => ['label' => 'Social', 'width' => 1200, 'height' => 630],
    'square' => ['label' => 'Square', 'width' => 800, 'height' => 800],
]],
```

In the editor's **Crops** tab, frame each one by hand; the result is a file of exactly that size, cut from the
original (which is not changed) and re-cut when the file is replaced. Use it like a conversion:
`MediaLibrary::conversionUrl($media, 'og')`, `<x-media-library::image curation="og" />`.

## On the fly

`MediaLibrary::renderUrl($media, ['w' => 640, 'h' => 360, 'fit' => 'crop', 'fm' => 'webp', 'q' => 75, 'blur' => 0])`
returns a **signed** URL; the rendition is made once, cached on the disk, and served with long cache headers.
Unsigned or altered URLs get 403, so nobody can make the server render arbitrary sizes.
