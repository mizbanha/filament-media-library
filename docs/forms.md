# Form field

```php
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;

MediaPickerField::make('image_id');                         // one id in a column
MediaPickerField::make('gallery_ids')->multiple();          // a JSON list of ids
MediaPickerField::make('gallery')->collection('gallery')    // a HasMediaLibrary collection
    ->multiple();
```

The field opens the library as a picker: browse, search, filter, upload (drop files on the field itself, too)
and choose. Multiple selections keep their order and can be re-ordered by dragging.

| Method | |
|---|---|
| `multiple()` | several files |
| `minItems(2)` / `maxItems(8)` | enforced while picking and again on save |
| `acceptedTypes(['image/*', 'application/pdf', '.zip'])`, `images()` | only these can be chosen *or uploaded* here |
| `folder('Products')`, `folder(12, lock: true)` | open in a folder (created when missing); `lock` keeps the picker inside it |
| `requireAlt()` | a file without alt text cannot be chosen (its details open instead) |
| `tags(['banner'])` | open filtered to these tags |
| `previewConversion('medium')` | which size the field previews with (`thumb` by default) |
| `reorderable(false)` | no drag ordering |

Validation on save checks that every id still exists, is of an allowed type and the count is within bounds,
whatever the browser sent.

## Folders made for each record

```php
'auto_folders' => ['mode' => 'collection'],   // false | 'model' | 'record' | 'collection'
```

Opening the library from a field puts the person in a folder made for what they are editing —
`Posts/`, `Posts/My first post #12/` or `Posts/My first post #12/Gallery/` — so uploads are filed on their own.
The folder is made when the library is opened from that field, never just because a form was shown. On a create
page the files go to the model's folder and move into the record's once it is saved. Per field:
`->autoFolder('collection')` or `->autoFolder(false)`; an explicit `->folder()` always wins.

Names: a model's static `mediaLibraryFolderLabel()` or `auto_folders.labels`, a record's `mediaLibraryFolderName()`
or its `auto_folders.title` attribute (else `name`, `title`, `label`, `slug`), plus its id. With `HasMediaLibrary`
the folder follows a rename (`sync_name`), and `on_delete` decides what happens when the record is deleted for good:
`keep`, `delete_empty` or `trash` its files. `media-library:prune` removes auto folders left empty for a day.

## Picking from another source

`->source('archive')` picks from another library source and stores `"archive:12"` — see [Sources](/sources).

## Swapping every image field at once

If your project builds image fields through one factory, expose a hook and point `field_hook` at it:

```php
'field_hook' => [App\Filament\Support\ImageField::class, 'resolveUsing'],
```

## Relation managers

```php
'attach' => [
    App\Filament\Resources\Products\RelationManagers\ImagesRelationManager::class => [
        'foreign_key' => 'media_id', 'primary_column' => 'is_primary', 'defaults' => ['is_active' => true],
    ],
],
```

adds "Add from library" to that table; chosen files become rows, the first one primary when there is none.
