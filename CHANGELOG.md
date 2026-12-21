# Changelog

All notable changes to `mizbanha/filament-media-library` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.1.0] - 2026-12-21

### Added

- TinyMCE support through amidesfahani/filament-tinyeditor (v5.0.10 / v4.0.16 or later): `MediaLibraryPicker` makes the library the editor's
  media picker (a toolbar button and the browse button of the image, media and link dialogs), and
  `MediaLibraryAttachmentProvider` stores images pasted, dropped or uploaded in the editor as library items. See
  the rich editor docs.

### Fixed

- The library opened from a TinyMCE dialog or a fullscreen editor now opens above it (it opened underneath and
  could not be clicked).

## [2.0.0] - 2026-12-14

First public release, under the MIT license.

### Changed

- Released as open source under the MIT license (was proprietary).
- README rewritten for the Filament plugin directory: standard installation and usage, absolute links, a
  2560×1440 light-theme plugin image (`docs/screenshots/plugin.jpg`). The "install without committing" guide moved
  to the installation docs.
- `composer.json`: a one-sentence description, keywords and homepage.
- PDF posters made in the browser use pdf.js 4.10.38 (was 3.11.174), loaded as an ES module from cdnjs with
  Subresource Integrity.

### Security

- Uploads never keep an executable or browser-rendered extension (`.php`, `.phtml`, `.phar`, `.html`, `.svgz`
  and others). The check is always on: before, a file such as `shell.php` with image bytes passed the type
  rules on its MIME type alone and was stored under its own name.
- Disk sources: folder names starting with a dot (`.`, `..`, `.hidden`) are refused, and a folder path that would
  leave the source's root is rejected. Renaming a file to an executable extension keeps the file's own extension.
- The details panel, downloads and chosen-file previews now check the folder's access rules (private, password,
  members) as well as the policy. `detailId` is locked, so the browser can no longer point it at any file.
- Upload from a link connects to the address that passed the public-address check, so DNS rebinding can no
  longer point the request at an internal one.
- On-the-fly renditions of a private image are stored as private and served through a link that expires, like the
  file itself.
- A folder password allows five wrong tries a minute per person and folder.
- SVG sanitising also removes `<animate>`/`<set>` that rewrite a link, and `javascript:` in animation values.
- Images over `security.max_pixels` are no longer decoded by the image editor or by on-the-fly renditions (disk
  source files never passed the upload checks).
- New `security.max_open_uploads` (default 20) limits the unfinished chunked uploads one person may hold.
- The duplicate check ignores copies in folders the person cannot see, so their names and ids no longer leak.
- Picker fields refuse a newly chosen file the person cannot see, and show no URL for one already saved there.
- `$constraints` on the library component is locked.
- pdf.js (PDF posters in the browser) loads with Subresource Integrity and `isEvalSupported: false`, the fix for
  CVE-2024-4367.

## 2026-11-12 — v2 (not tagged)

### Added

- Native media model, conversions, responsive images (`srcset`), focal points, curations, tags, filters, list
  view, trash and versions.
- Chunked and resumable uploads, direct-to-S3 multipart uploads, upload security checks.
- Folder access (private, password, members), audit log, multi-tenancy.
- Image editor v2, table column, infolist entry, rich-editor plugin, Blade components, `HasMediaLibrary`.
- Spatie Media Library mode; tag driver setting (native or `spatie/laravel-tags`) and `media-library:tags-migrate`.
- Subtitles (WebVTT/SRT) for video and audio, translatable transcripts and transcript search.
- Auto folders per model, record or collection (`auto_folders.mode`, `->autoFolder()`).
- Library sources: several libraries side by side (native, Spatie, custom model, disk), with
  `media-library:sources` and `media-library:sync`; upload settings per source.
- Docs site, Persian and English READMEs, Arabic, German and Turkish translations, Larastan, CI matrix,
  Laravel Boost guideline.

### Fixed

- Plugin double registration, the editor canvas transform, overlays on the library page, the installer's Spatie
  detection, JSON alt-text matching.

## 2026-11-11 — initial import (not tagged)

### Added

- First version: library page, processing, watermarks, image editor and settings.
