# Filament Media Library

One library for every file in a Filament panel — and on the website it powers.

- **Organise**: nested folders, tags, search across names, alt text and tags, filters (type, date, size, orientation,
  uploader, licence, missing alt text, unused, duplicates), grid and list views, trash.
- **Upload anything, safely**: resumable chunked uploads with pause / resume / retry, direct-to-S3 multipart, upload
  from a link, duplicate detection, SVG sanitising, zip-bomb and macro checks, virus scanning, quotas.
- **Images done right**: optimisation and format conversion on upload, watermarks, thumbnails and named sizes,
  responsive `srcset` in WebP/AVIF, focal points, hand-framed crops per size, on-the-fly signed renditions.
- **Edit in place**: crop, rotate, straighten, colour (exposure → hue), filters, text and shapes, watermark, resize;
  every save keeps the previous file as a version.
- **PDF, video, audio**: inline previews, posters (ffmpeg, or rendered in the browser), durations, page counts.
- **Fits any project**: the package's own tables, your existing media model, or Spatie Media Library underneath;
  multi-tenancy; per-folder access; an audit log; events for everything.
- **Everywhere in Filament**: form field, table column, infolist entry, rich-editor button, relation-manager
  "add from library", a library page, a dashboard widget.

```php
MediaPickerField::make('cover_id')->images()->requireAlt();
MediaColumn::make('cover_id')->circular();
MediaEntry::make('gallery')->collection('gallery');
```

```blade
<x-media-library::picture :media="$post->cover_id" sizes="(min-width: 1024px) 50vw, 100vw" />
```

Requirements: PHP 8.3+, Laravel 12+, Filament 4 or 5. Optional: ffmpeg (video posters), Imagick (server-side PDF
thumbnails), ClamAV (virus scanning), `league/flysystem-aws-s3-v3` (direct S3 uploads),
`spatie/laravel-medialibrary` (Spatie mode).
