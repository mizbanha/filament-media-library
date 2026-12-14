# Upgrading from 1.x

1. `composer update mizbanha/filament-media-library`
2. `php artisan migrate` — adds the optional columns to your media table (all nullable) and the new tables
   (tags, attachments, versions, audit log, folder members). Nothing existing changes.
3. `php artisan media-library:regenerate` — thumbnails and sizes for files uploaded before.
4. Run a queue worker (or `'conversions_queue' => 'sync'`).

Behaviour changes:

- The default `model` is now the package's own model. If you relied on the default `App\Models\Media`, set
  `'model' => App\Models\Media::class` (projects with a published config already have it).
- `accepted_types` defaults to images, video, audio, PDF and common documents (was images only). Set it explicitly
  to keep 1.x behaviour.
- Edits and replacements keep the old file as a version instead of deleting it (`'versions' => ['enabled' => false]`
  for 1.x behaviour).
- The library page, audit-log page and widget follow `navigation.enabled`, `audit.page` and `widget`.
- The browser uploads in chunks through `/media-library/uploads` (`routes.prefix`, `routes.middleware`).
