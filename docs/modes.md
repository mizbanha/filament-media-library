# Storage modes

The UI, the fields and the API are the same in all three; only where records and files live differs.

## Native (default)

The package's `Mizbanha\FilamentMediaLibrary\Models\Media` and its tables (`media`, `media_folders`, `media_tags`,
`media_taggables`, `mediables`, `media_versions`, `media_audits`, `media_folder_members`). Translations of title,
alt text, caption and description are built in (JSON), no extra package needed. Extend the model to add your own:

```php
class Media extends \Mizbanha\FilamentMediaLibrary\Models\Media { /* … */ }
// config: 'model' => App\Models\Media::class
```

## Custom: your existing media model

```php
'model' => App\Models\Media::class,
'storer' => App\Services\MyStorer::class, // optional: store(UploadedFile $file, array $meta, ?int $userId): Model
```

Your table needs the core columns (`disk, directory, filename, original_filename, mime_type, extension, size_bytes,
width, height, title, alt_text, caption, is_active, created_by, created_at`). The package migration **adds** the
optional ones its features use — all nullable, nothing existing is changed:

| Column | Feature |
|---|---|
| `uuid`, `checksum` | stable public ids, duplicate detection |
| `focal_x`, `focal_y` | focal point |
| `conversions`, `curations`, `custom_properties` | thumbnails & sizes, named crops, poster/pages |
| `version` | versions |
| `visibility` | private files |
| `credit`, `license`, `license_expires_at` | licences |
| `tenant_id` | multi-tenancy |
| `deleted_at` | trash (also needs `SoftDeletes` on your model) |
| `description` | description field |

Set `'extend_host_table' => false` to add none of them; each feature whose column is missing simply stays off
(`php artisan media-library:doctor` shows which). Translations: if your model uses spatie/laravel-translatable
(or any trait with the same `getTranslation` / `setTranslation` API), the language tabs appear.

## Spatie: files stored by spatie/laravel-medialibrary

```bash
composer require spatie/laravel-medialibrary
php artisan media-library:install --mode=spatie
```

Each library item keeps its file as a Spatie media item (collection `file`), so Spatie stores it, generates the
conversions from `media-library.conversions` and the responsive images. Folders, tags, translations, focal
points, versions of metadata and the whole UI remain the library's. Because Spatie's table is called `media`,
the library's table becomes `library_media` (the installer sets `tables.media`).

::: tip One config file for both packages
Spatie Media Library also reads `config('media-library')`. The two packages use different keys
(`disk` / `disk_name`, `model` / `media_model`, …), so they share `config/media-library.php` without clashing:
add Spatie's own keys (`disk_name`, `queue_conversions_by_default`, `path_generator`…) to the same file when you
need them.
:::
