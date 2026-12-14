## mizbanha/filament-media-library

A media library for Filament 4/5 (folders, tags, conversions, an image editor, pickers). It is added to every
panel automatically; configuration lives in `config/media-library.php` (deep-merged over the package defaults).

### Storing references to files
- A single file in a column: store the media id (`image_id`, nullable foreign key to the media table).
  Use `MediaPickerField::make('image_id')` in forms, `MediaColumn::make('image_id')` in tables,
  `MediaEntry::make('image_id')` in infolists.
- Several files: either a JSON column of ids with `->multiple()`, or — preferred — a collection through the
  `HasMediaLibrary` trait (no table of your own):

@verbatim
<code-snippet name="Collections on a model" lang="php">
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;

class Product extends Model
{
    use HasMediaLibrary;

    public function registerMediaCollections(): void
    {
        $this->mediaCollection('cover')->single()->accepts('image/*');
        $this->mediaCollection('gallery')->accepts('image/*')->max(12)->conversion('card', 600, 400);
    }
}

// Form / table / infolist
MediaPickerField::make('gallery')->collection('gallery')->multiple()->images()->maxItems(12);
MediaColumn::make('gallery')->collection('gallery')->stacked()->limit(4);
MediaEntry::make('gallery')->collection('gallery');

// Code
$product->attachMedia([$id1, $id2], 'gallery');
$product->syncMedia($ids, 'gallery');
$product->getFirstMediaUrl('cover', 'thumb');
</code-snippet>
@endverbatim

### Picker options
`->multiple()`, `->minItems()`, `->maxItems()`, `->acceptedTypes(['image/*', 'application/pdf'])`, `->images()`,
`->folder('Products', lock: true)`, `->requireAlt()`, `->tags(['banner'])`, `->previewConversion('medium')`.

### URLs and front-end output
- Always build URLs through `MediaLibrary::url($media)`, `MediaLibrary::conversionUrl($media, 'thumb')`,
  `MediaLibrary::srcset($media)` — never `Storage::url()` directly (private files need signed URLs, versions add `?v=`).
- On-the-fly sizes: `MediaLibrary::renderUrl($media, ['w' => 800, 'h' => 450, 'fit' => 'crop'])` (signed).
- Blade: `<x-media-library::image :media="$id" sizes="100vw" />`, `<x-media-library::picture>`,
  `<x-media-library::file :media="$id" player />`, `<x-media-library::gallery :media="$post->getMedia('gallery')" />`.

### Rich text
`RichEditor::make('body')->plugins([MediaLibraryRichContentPlugin::make()])->toolbarButtons([[...], ['mediaLibrary']])`.

### Storing files from code
`MediaLibrary::store(UploadedFile $file, ['title' => ..., 'alt_text' => ...], $userId, $folderId)` runs the full
pipeline (security checks, duplicates, optimisation, conversions, events). It throws `UploadRejected` with a
user-facing message.

### Extending
- Events: `MediaUploading` (call `$event->reject($reason)`), `MediaUploaded`, `MediaUpdated`, `MediaReplaced`,
  `MediaDeleted`, `MediaRestored`, `MediaMoved`, `ConversionsGenerated`, `FolderChanged`.
- Custom buttons: `MediaLibraryPlugin::make()->actions([MediaAction::make('name')->bulk()->action(fn (Collection $media) => ...)])`.
- Authorization: the media model's policy (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`); folder rules on top.
  `Gate::define('media-library.bypass-folder-access', ...)` lets admins ignore folder rules.

### Do not
- Do not delete media rows directly while they may be in use — the library refuses deletion of used files for a reason
  (`MediaUsage::isUsed($media)`).
- Do not hard-code the `media` table name; use `MediaLibrary::table()` / `MediaLibrary::tableName('folders')`.
- Commands: `media-library:install`, `media-library:doctor`, `media-library:regenerate`, `media-library:prune`, `media-library:licenses`.
