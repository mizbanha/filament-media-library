<?php

use Mizbanha\FilamentMediaLibrary\Models\Media;
use Mizbanha\FilamentMediaLibrary\Support\BasicStorer;

/*
|--------------------------------------------------------------------------
| Filament Media Library
|--------------------------------------------------------------------------
|
| Everything the library needs to know about the host application lives here.
| A host overrides any key by placing config/media-library.php in its own
| config directory (merged over these defaults key by key), or through .env.
| `php artisan media-library:install` publishes this file and walks through
| the choices; `php artisan media-library:doctor` checks the result.
|
*/

return [

    /*
     * Feature flag. Off: the package stays installed but dormant — no modal,
     * no toolbar button, and image fields fall back to whatever the host uses.
     */
    'enabled' => (bool) env('MEDIA_LIBRARY_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Storage model
    |--------------------------------------------------------------------------
    |
    | Three ways to run, all with the same UI:
    |
    |  native  (default) the package's model and tables — nothing to write.
    |  custom  the host's own media model (e.g. App\Models\Media) with the
    |          columns listed below; the package migration only ADDS the
    |          optional columns its features use (extend_host_table), all
    |          nullable. A feature whose column is missing stays off.
    |  spatie  files stored through spatie/laravel-medialibrary: set
    |          'model' => Mizbanha\FilamentMediaLibrary\Models\SpatieMedia::class
    |          'storer' => Mizbanha\FilamentMediaLibrary\Support\SpatieStorer::class
    |
    | The model needs: disk, directory, filename, original_filename, mime_type,
    | extension, size_bytes, width, height, title, alt_text, caption,
    | is_active, created_by, created_at (+ folder_id, added by the migration).
    | title/alt_text/caption may be plain strings or translatable (JSON).
    */
    'model' => env('MEDIA_LIBRARY_MODEL', Media::class),

    /*
     * Turns an upload into a record: store(UploadedFile $file, array $meta,
     * ?int $userId): Model. The file it receives has already been checked
     * and processed (see `processing`).
     */
    'storer' => BasicStorer::class,

    /* Who uploads: defaults to auth.providers.users.model. */
    'user_model' => null,

    'tables' => [
        'media' => 'media',
        'folders' => 'media_folders',
        'folder_members' => 'media_folder_members',
        'tags' => 'media_tags',
        'taggables' => 'media_taggables',
        'mediables' => 'mediables',
        'versions' => 'media_versions',
        'audits' => 'media_audits',
    ],

    /* Add the optional feature columns to a host's existing media table. */
    'extend_host_table' => true,

    /* The database connection of the library's own tables. Null: the application's default. */
    'connection' => env('MEDIA_LIBRARY_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Sources: several libraries side by side
    |--------------------------------------------------------------------------
    |
    | Everything in this file is the source called "default". Each entry here is
    | another one: a set of overrides of these keys plus a `driver`. The library
    | page switches between them, a field picks from one with ->source('archive')
    | and stores "archive:12" (the default source keeps plain ids). Optional
    | `can`: a Gate ability needed to open it. Then:
    |   php artisan media-library:sources --migrate
    |
    |   'archive' => [                    // the package's tables again, prefixed
    |       'label' => 'Archive', 'driver' => 'native', 'table_prefix' => 'archive_',
    |       'disk' => 's3', 'can' => 'see-archive',
    |   ],
    |   'legacy' => [                     // files kept by spatie/laravel-medialibrary
    |       'driver' => 'spatie',
    |   ],
    |   'assets' => [                     // the files already on a disk, browsed in place
    |       'driver' => 'disk', 'disk' => 's3', 'root' => 'assets',
    |       'metadata' => 'none',         // 'none' | 'sidecar' | 'indexed' (see Support\Disk\DiskSource)
    |       'private' => false,           // true: links are signed and expire
    |       'sync_ttl' => 30,             // seconds before an open folder is read again
    |   ],
    */
    'sources' => [],

    /*
    |--------------------------------------------------------------------------
    | Where files go
    |--------------------------------------------------------------------------
    |
    | directory: tokens {Y} {m} {d} {tenant} {folder}, e.g. 'media/{Y}/{m}'.
    | filename:  'uuid' (unguessable, default), 'original' (readable name with
    |            a short unique suffix), or fn (UploadedFile $file, string $ext): string
    */
    'disk' => env('MEDIA_LIBRARY_DISK', 'public'),
    'directory' => env('MEDIA_LIBRARY_DIRECTORY', 'media'),
    'filename' => 'uuid',

    /*
     * Private files (visibility "private" in the details panel) live on this
     * disk and are only reachable through signed links that expire.
     */
    'private' => [
        'disk' => env('MEDIA_LIBRARY_PRIVATE_DISK', 'local'),
        'url_ttl' => 30, // minutes
    ],

    'routes' => [
        'prefix' => 'media-library',
        /* For chunked uploads: the panel's session and login. */
        'middleware' => ['web', 'auth'],
    ],

    /*
    |--------------------------------------------------------------------------
    | What may be uploaded
    |--------------------------------------------------------------------------
    |
    | '*' for anything, or a comma-separated list / array of MIME types,
    | wildcards and extensions: 'image/*', 'image/*,application/pdf,.zip'.
    | Checked in the browser first and against the real content on the server.
    | A field can narrow this further (MediaPickerField::acceptedTypes()).
    */
    'accepted_types' => env('MEDIA_LIBRARY_ACCEPT', 'image/*,video/*,audio/*,application/pdf,.zip,.docx,.xlsx,.pptx,.csv,.txt'),
    'max_size_kb' => (int) env('MEDIA_LIBRARY_MAX_KB', 102400),

    /* Same bytes uploaded twice: 'warn' (offer the existing file), 'reject', 'allow'. */
    'duplicates' => 'warn',

    'uploads' => [
        /* Files are sent in resumable chunks of this size (pause, resume, retry). */
        'chunk_size_mb' => 5,
        /* Simultaneous uploads. */
        'parallel' => 2,
        /* S3-compatible disks: browser → bucket directly (presigned multipart). */
        's3_direct' => (bool) env('MEDIA_LIBRARY_S3_DIRECT', false),
        /* Offer "upload from a link" (fetched server-side, SSRF-protected). */
        'from_url' => true,
    ],

    'remote' => [
        'timeout' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    */
    'security' => [
        /* Unfinished chunked uploads one person may have open at once (each up to the max file size). 0: no limit */
        'max_open_uploads' => 20,
        /* Refuse "photo.php.jpg" and friends. */
        'block_double_extensions' => true,
        /* Strip scripts, event handlers and remote references from SVGs. */
        'sanitize_svg' => true,
        /* Refuse macro-enabled Office files (.docm, .xlsm, docx with vbaProject…). */
        'block_macros' => true,
        /* Refuse zips that unpack to far more than they weigh. */
        'zip_bomb' => true,
        'zip_max_entries' => 10000,
        'zip_max_unpacked_mb' => 1024,
        'zip_max_ratio' => 100,
        /* Refuse images bigger than this many pixels (decompression bombs). 0: off */
        'max_pixels' => 60_000_000,
        /* Per user per minute. 0: off */
        'uploads_per_minute' => 120,
        /* Storage quotas in MB. 0: none */
        'quota_per_user_mb' => 0,
        'quota_per_tenant_mb' => 0,
        /*
         * Virus scanning: a class implementing Contracts\VirusScanner, e.g.
         * Mizbanha\FilamentMediaLibrary\Support\ClamAvScanner::class. Null: off.
         */
        'scanner' => env('MEDIA_LIBRARY_SCANNER'),
        /* Scanner unreachable: refuse the upload (true) or let it through. */
        'scanner_fail_closed' => true,
        'clamav' => [
            'socket' => env('CLAMAV_SOCKET', 'unix:///var/run/clamav/clamd.ctl'),
            'timeout' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Library features
    |--------------------------------------------------------------------------
    */

    /* Folders. Off: one flat library. */
    'folders' => (bool) env('MEDIA_LIBRARY_FOLDERS', true),

    /*
     * Folders the library makes for what a file is uploaded to, from a MediaPickerField:
     *   false        off (default) — uploads go to the folder that is open
     *   'model'      Posts/
     *   'record'     Posts/My first post #12/
     *   'collection' Posts/My first post #12/Gallery/
     * Per field: ->autoFolder('collection') or ->autoFolder(false). A folder is made when
     * someone opens the library from that field. Names: a model's static
     * mediaLibraryFolderLabel() / labels below, a record's mediaLibraryFolderName() /
     * the 'title' attribute (else name, title, label, slug) plus its id.
     */
    'auto_folders' => [
        'mode' => env('MEDIA_LIBRARY_AUTO_FOLDERS', false),
        /* [App\Models\Post::class => 'Blog posts'] */
        'labels' => [],
        'title' => null,
        /* Rename a record's folder when the record is renamed (models with HasMediaLibrary). */
        'sync_name' => true,
        /* A record deleted for good: 'keep' its folders, 'delete_empty' ones, or 'trash' their files first. */
        'on_delete' => 'keep',
        /* media-library:prune removes auto folders left empty for a day. */
        'prune_empty' => true,
    ],

    /* Per-folder access: public, members (users/roles), private, password. */
    'folder_access' => [
        'enabled' => true,
    ],

    'tags' => [
        'enabled' => true,
        /*
         * 'native': the library's own media_tags tables (translatable, per tenant).
         * 'spatie': spatie/laravel-tags — the project's tags/taggables, kept apart by 'type'
         *           (with ':{tenant}' appended when tenancy is on). Move existing tags with
         *           php artisan media-library:tags-migrate --to=spatie
         * Or a class implementing Support\Tags\TagDriver.
         */
        'driver' => env('MEDIA_LIBRARY_TAGS_DRIVER', 'native'),
        'type' => 'media',
    ],

    /* Subtitle tracks for video and audio, one WebVTT file per language (SRT is converted). */
    'captions' => [
        'enabled' => true,
        'formats' => ['vtt', 'srt'],
        'max_kb' => 512,
    ],

    /* A translatable transcript on video and audio (needs the `transcript` column). */
    'transcripts' => [
        'enabled' => true,
        /* Library search also looks in transcripts. */
        'searchable' => true,
        /* Adding subtitles fills an empty transcript of that language from their text. */
        'from_captions' => true,
    ],

    /* Deleted files go to a trash first (needs a model with SoftDeletes). */
    'trash' => [
        'enabled' => true,
        /* Emptied automatically after this many days (media-library:prune). 0: never */
        'days' => 30,
    ],

    /* Replacing or editing a file keeps the old one as a version. */
    'versions' => [
        'enabled' => true,
        'keep' => 10,
        /* Also drop versions older than this. 0: keep by count only */
        'days' => 0,
    ],

    /* A focal point per image: every crop keeps it in frame. */
    'focal_point' => true,

    /* Alt text must be filled (in the app locale) before a file can be chosen. */
    'require_alt' => (bool) env('MEDIA_LIBRARY_REQUIRE_ALT', false),

    /* Credit, licence and licence expiry per file; expiry warnings. */
    'license' => [
        'enabled' => true,
        'types' => ['all-rights-reserved', 'cc-by', 'cc-by-sa', 'cc0', 'royalty-free', 'editorial'],
        /* Notify uploaders this many days before a licence runs out. */
        'warn_days' => 14,
    ],

    'audit' => [
        'enabled' => true,
        /* 'table' (media_audits) or 'activitylog' (spatie/laravel-activitylog). */
        'driver' => 'table',
        /* An "audit log" page in the panel (shown in navigation with the library page). */
        'page' => true,
    ],

    /*
     * Multi-tenancy: every file, folder and tag belongs to a tenant. The
     * tenant is Filament's current tenant, or what `resolver` returns.
     */
    'tenancy' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_TENANCY', false),
        'column' => 'tenant_id',
        'resolver' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel
    |--------------------------------------------------------------------------
    */
    'navigation' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_NAVIGATION', false),
        'label' => null,
        'group' => null,
        'icon' => 'heroicon-o-photo',
        'sort' => null,
        'slug' => 'media-library',
    ],

    /* The toolbar button that opens the library to browse and manage files. */
    'toolbar_button' => (bool) env('MEDIA_LIBRARY_TOOLBAR_BUTTON', true),

    /* The dashboard widget (files, missing alt text, licences, trash). Or ->widget() on the plugin. */
    'widget' => false,

    /* Schedule media-library:prune (daily) and media-library:licenses (08:00). */
    'schedule' => true,

    /* 'grid' or 'list' — each person's choice is remembered. */
    'default_view' => 'grid',

    'per_page' => 48,

    /*
    |--------------------------------------------------------------------------
    | Languages and dates
    |--------------------------------------------------------------------------
    |
    | Title / alt text / caption / description in several languages, when the
    | model stores them as translations (the package model does).
    |
    | locales — first match wins:
    |   1. this key: ['fa', 'en'], ['fa' => ['native' => 'فارسی', 'dir' => 'rtl'], …]
    |      or a callable returning either
    |   2. mcamara/laravel-localization's `supportedLocales`
    |   3. the application locale alone
    */
    'translations' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_TRANSLATIONS', true),
        'locales' => null,
    ],

    /* fn ($date, ?string $format): string — e.g. a Jalali formatter. Null: Y-m-d H:i */
    'date_formatter' => null,
    'date_format' => null,

    /*
    |--------------------------------------------------------------------------
    | Image processing on upload
    |--------------------------------------------------------------------------
    */
    'processing' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_PROCESSING', true),
        /* 'gd', 'imagick' or null (imagick when loaded). */
        'driver' => null,
        /* Fix EXIF rotation, shrink to fit (never enlarge), drop metadata (incl. GPS). */
        'optimize' => true,
        'max_width' => 2400,
        'max_height' => 2400,
        /* 'original' (untouched) | 'keep' (same format, re-encoded) | 'webp' | 'avif' | 'jpeg' | 'png' */
        'format' => env('MEDIA_LIBRARY_FORMAT', 'webp'),
        'quality' => (int) env('MEDIA_LIBRARY_QUALITY', 82),
        /* Let the person uploading choose format, quality, optimise and watermark per batch. */
        'allow_override' => true,
        'skip' => ['image/gif', 'image/svg+xml'],
    ],

    /*
     * A logo (or text) placed on uploaded images, and offered in the editor.
     * image: absolute path to a PNG, or a callable returning one. `gallery`
     * adds more logos to choose from in the editor: ['Light' => path, …].
     */
    'watermark' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_WATERMARK', false),
        'image' => null,
        'gallery' => [],
        /* Text instead of a logo, e.g. '© example.com'. */
        'text' => null,
        /* TTF/OTF font for the text watermark (e.g. Vazirmatn for Persian). */
        'font' => null,
        'position' => 'bottom-right',
        'margin' => 3,
        'width' => 18,
        'opacity' => 70,
        'min_size' => 400,
        'allow_override' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Conversions
    |--------------------------------------------------------------------------
    |
    | Named sizes made for every image (and from video / PDF posters), in the
    | background. fit: crop (fill the box, around the focal point), contain
    | (fit inside, never enlarged), fill (exact). 'thumb' is what the library
    | grid, pickers and table columns show.
    */
    'conversions_enabled' => true,
    'conversions' => [
        'thumb' => ['width' => 400, 'height' => 400, 'fit' => 'crop', 'quality' => 75],
        'medium' => ['width' => 1024, 'fit' => 'contain'],
        'large' => ['width' => 1920, 'fit' => 'contain'],
    ],
    /* Queue for conversions: null (default queue), a name, or 'sync' (during the request). */
    'conversions_queue' => null,

    /* srcset widths and formats for <x-media-library::image> / ::picture. */
    'responsive' => [
        'enabled' => true,
        'widths' => [320, 640, 960, 1280, 1920],
        'formats' => ['webp'],
        'quality' => 80,
        /* A ~1 KB blurred preview shown while the image loads. */
        'placeholder' => true,
    ],

    /* On-the-fly renditions through signed URLs (MediaLibrary::renderUrl). */
    'render' => [
        'max_size' => 3000,
        /* An image without a stored thumbnail is shown through the renderer instead of at full size. */
        'thumbnails' => false,
    ],

    /* Video posters and durations, PDF thumbnails fall back to the browser (pdf.js). */
    'ffmpeg' => [
        'enabled' => true,
        'ffmpeg' => env('FFMPEG_BINARY', 'ffmpeg'),
        'ffprobe' => env('FFPROBE_BINARY', 'ffprobe'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Image editor
    |--------------------------------------------------------------------------
    */
    'editor' => [
        'enabled' => (bool) env('MEDIA_LIBRARY_EDITOR', true),
        'aspect_ratios' => ['1:1', '4:3', '3:2', '16:9', '9:16'],
        /*
         * Named crops made per image ("curations"): pick one in the editor,
         * frame it by hand, get a file of exactly that size. Used through
         * MediaLibrary::conversionUrl($media, 'og') and the Blade components.
         */
        'curations' => [
            'og' => ['label' => 'Social (1200×630)', 'width' => 1200, 'height' => 630],
            'square' => ['label' => 'Square (800×800)', 'width' => 800, 'height' => 800],
        ],
        /* Fonts for text annotations and text watermarks (CSS font-family names). */
        'fonts' => ['Vazirmatn', 'Tahoma', 'Arial', 'Georgia', 'Courier New'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Host integration
    |--------------------------------------------------------------------------
    */

    /* fn (string $name): Field hook the host exposes to swap its image fields. */
    'field_hook' => null,

    /*
     * Where else a media id can be referenced besides real foreign keys (found
     * automatically): rows of this key/value model whose key matches.
     */
    'usage' => [
        'settings' => null,
        // ['model' => App\Models\Setting::class, 'key_column' => 'key',
        //  'value_column' => 'value', 'key_pattern' => '/(^|_)(image|logo)(_id)?$/'],
    ],

    /*
     * Relation managers that get an "add from library" button, keyed by class:
     * foreign key on the related rows, defaults for new rows, optional boolean
     * "primary" column for the first one.
     */
    'attach' => [],
];
