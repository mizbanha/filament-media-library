# Sources & the disk driver

One panel can show several libraries side by side, each with its own records and files: a second set of the
package's tables, files kept by Spatie Media Library, your own model, or simply **the files already on a disk**.
Everything in `config/media-library.php` is the source called `default`; every entry under `sources` is another one,
a set of overrides of those keys plus a `driver`.

```php
'sources' => [
    'archive' => ['label' => 'Archive', 'driver' => 'native', 'table_prefix' => 'archive_', 'disk' => 's3'],
    'legacy'  => ['label' => 'Old site', 'driver' => 'spatie'],
    'assets'  => ['label' => 'Brand assets', 'driver' => 'disk', 'disk' => 's3', 'root' => 'assets', 'metadata' => 'sidecar'],
],
```

```bash
php artisan media-library:sources --migrate   # list the sources, create the tables of those that have their own
```

| Driver | What it is | Defaults it sets |
|---|---|---|
| `native` | the package's tables again | `table_prefix` (e.g. `archive_`) or another `connection` |
| `spatie` | files kept by spatie/laravel-medialibrary | the Spatie model and storer, table `library_media` |
| `custom` | your own model | set `model` (and `storer`) yourself |
| `disk` | the files on a disk, browsed in place | see below |

A source may require a Gate ability: `'can' => 'see-archive'`. The library page shows a switch between the sources
the signed-in person may open.

## Picking from a source

```php
MediaPickerField::make('poster_id')->source('archive');
MediaPickerField::make('posters')->collection('posters')->source('assets')->multiple();
```

The field stores `"archive:12"` — a file of the default source keeps its plain id, so nothing changes for fields that
use the default source. Everything that renders a stored value understands both: `MediaColumn`, `MediaEntry`, the
Blade components, the rich editor and `MediaLibrary::resolve($value)` / `resolveMany($values)`. A
`HasMediaLibrary` collection may mix sources; each source's attachments live in that source's own `mediables`
table (the default one keeps its foreign key).

## The disk driver

`'driver' => 'disk'` shows the files that are already on a disk — an S3 bucket, a shared folder — with its
directories as folders. What the library does happens to the files themselves: an upload is saved under the name it
was uploaded with, renaming or moving a file renames or moves it on the disk, a new or renamed folder is a directory,
deleting deletes. Files added or removed by anything else appear or disappear the next time their folder is opened
(at most every `sync_ttl` seconds); `php artisan media-library:sync assets` reads the whole disk at once (search only
finds what has been read).

| Option | |
|---|---|
| `disk`, `root` | where the files are |
| `metadata` | where titles, alt text, tags and focal points are kept — see below |
| `private` | `true`: links are signed and expire |
| `sync_ttl` | seconds before an open folder is read from the disk again (default 30) |

| `metadata` | The index | Details |
|---|---|---|
| `none` | a SQLite file under `storage/media-library/` — nothing in your database | kept on this server's index |
| `sidecar` | the same SQLite file | also written to a hidden `.{name}.json` next to each file, so they travel with the disk and survive a rebuilt index |
| `indexed` | the package's tables in your database (`table_prefix`, default `{source}_`) | in the database, for several servers sharing one library |

Thumbnails and other derived files go to one hidden `.media-library/` directory at the root, so the directories
stay as they were; files found on the disk get their thumbnails rendered on first view. A disk source stores files
as uploaded (no format change, no versions) and has no tenancy.

## Another database connection

`'connection' => 'media'` puts the library's own tables on another connection — for the default source, or any
source. The `media-library:sources --migrate` command creates them there.
