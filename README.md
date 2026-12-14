# Media Library for Filament

A complete media library for Filament 4 and 5, with folders, tags, uploads, image editing, conversions and
access control, used from forms, tables, infolists, the rich editor and your website.

<img class="filament-hidden" src="https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/plugin.jpg" alt="Media library: folders, grid and the details panel">

## Features

- **Organise:** nested folders (or made per record), tags (native or `spatie/laravel-tags`), search across names,
  alt text and tags, filters, grid and list views, trash.
- **Upload safely:** chunked and resumable uploads, direct-to-S3 multipart, upload from a link, duplicate
  detection, real-type checks, SVG sanitising, macro and zip-bomb checks, virus scanning, quotas.
- **Images:** optimisation and WebP/AVIF conversion, watermarks, named sizes, responsive `srcset`, focal points,
  hand-framed crops, signed on-the-fly renditions.
- **Edit in place:** crop, straighten, colour, filters, text and shapes, watermark, resize. Every save keeps the
  previous file as a version.
- **PDF, video and audio:** previews, posters, durations, subtitles (WebVTT/SRT) and transcripts.
- **Govern:** per-folder access (private, password, members), private files, required alt text, audit log,
  licences, multi-tenancy.
- **Everywhere in Filament:** form field, table column, infolist entry, rich-editor button, relation-manager
  attach, library page and dashboard widget.
- **Fits any project:** the package's own tables, your existing media model, Spatie Media Library underneath, or
  the files of a disk browsed in place, side by side as sources.
- **Translations:** English, Persian, Arabic, German and Turkish. Dark mode supported.

## Requirements

- PHP 8.3+, Laravel 12 or 13, Filament 4 or 5
- Optional: ffmpeg (video posters), Imagick (server-side PDF thumbnails), ClamAV (virus scanning),
  `league/flysystem-aws-s3-v3` (direct S3 uploads), `spatie/laravel-medialibrary` (Spatie mode)

## Installation

```bash
composer require mizbanha/filament-media-library
php artisan media-library:install
```

The installer asks where library records live (the package's tables, your own model, or Spatie Media Library),
writes `config/media-library.php`, runs the migrations and links the public disk. Then check the setup:

```bash
php artisan media-library:doctor
```

The plugin attaches itself to every panel. Register it yourself only to configure it:

```php
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;

$panel->plugin(
    MediaLibraryPlugin::make()
        ->widget(), // dashboard overview
);
```

Access goes through your media model's policy (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`).
Conversions run on the queue, so keep a worker running or set `conversions_queue` to `sync`.

## Usage

```php
use Filament\Forms\Components\RichEditor;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Infolists\MediaEntry;
use Mizbanha\FilamentMediaLibrary\RichEditor\MediaLibraryRichContentPlugin;
use Mizbanha\FilamentMediaLibrary\Tables\MediaColumn;

MediaPickerField::make('cover_id')->images()->requireAlt();
MediaPickerField::make('gallery')->collection('gallery')->multiple()->maxItems(12);

MediaColumn::make('cover_id')->circular();

MediaEntry::make('gallery')->collection('gallery');

RichEditor::make('body')->plugins([MediaLibraryRichContentPlugin::make()]);
```

On the website:

```blade
<x-media-library::picture :media="$post->cover_id" sizes="(min-width: 1024px) 50vw, 100vw" />
```

## Screenshots

| | |
|---|---|
| ![List view and filters](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/11-list-filters.jpg) | ![Image editor](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/12-editor-v2.jpg) |
| List view, filters and details | Image editor |
| ![Uploads](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/13-uploads.jpg) | ![Form field and picker](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/08-form-field.jpg) |
| Chunked uploads, PDF and video posters | Form field |
| ![Table column](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/14-table-column.jpg) | ![Dark mode](https://raw.githubusercontent.com/mizbanha/filament-media-library/main/docs/screenshots/10-dark.jpg) |
| Table column | Dark mode |

## Documentation

Full documentation is in [docs](https://github.com/mizbanha/filament-media-library/blob/main/docs/index.md):
[installation](https://github.com/mizbanha/filament-media-library/blob/main/docs/installation.md),
[storage modes](https://github.com/mizbanha/filament-media-library/blob/main/docs/modes.md),
[sources](https://github.com/mizbanha/filament-media-library/blob/main/docs/sources.md),
[forms](https://github.com/mizbanha/filament-media-library/blob/main/docs/forms.md),
[tables](https://github.com/mizbanha/filament-media-library/blob/main/docs/tables.md),
[uploads](https://github.com/mizbanha/filament-media-library/blob/main/docs/uploads.md),
[conversions](https://github.com/mizbanha/filament-media-library/blob/main/docs/conversions.md),
[editor](https://github.com/mizbanha/filament-media-library/blob/main/docs/editor.md),
[access](https://github.com/mizbanha/filament-media-library/blob/main/docs/access.md),
[security](https://github.com/mizbanha/filament-media-library/blob/main/docs/security.md),
[commands](https://github.com/mizbanha/filament-media-library/blob/main/docs/commands.md),
[configuration](https://github.com/mizbanha/filament-media-library/blob/main/docs/configuration.md).
Persian guide: [README_FA.md](https://github.com/mizbanha/filament-media-library/blob/main/README_FA.md).

## Testing

```bash
composer test       # Pest (Testbench, SQLite)
composer analyse    # Larastan
composer format     # Pint
```

## Changelog

See [CHANGELOG.md](https://github.com/mizbanha/filament-media-library/blob/main/CHANGELOG.md).

## Credits

Sample photos in the screenshots come from Wikimedia Commons; authors and licences are listed in
[CREDITS.md](https://github.com/mizbanha/filament-media-library/blob/main/docs/screenshots/CREDITS.md).

## License

The MIT License (MIT). See [LICENSE.md](https://github.com/mizbanha/filament-media-library/blob/main/LICENSE.md).
