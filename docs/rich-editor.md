# Rich editor

```php
use Filament\Forms\Components\RichEditor;
use Mizbanha\FilamentMediaLibrary\RichEditor\MediaLibraryRichContentPlugin;

RichEditor::make('body')
    ->plugins([MediaLibraryRichContentPlugin::make()])
    ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['mediaLibrary'], ['undo', 'redo']]);
```

The **Insert from library** button opens a dialog with the picker and a size (original or any conversion).
Images are inserted with their alt text in the current language; other files as links.
`MediaLibraryRichContentPlugin::make()->acceptedTypes(['image/*'])` limits what can be chosen.

## TinyMCE (amidesfahani/filament-tinyeditor)

With [filament-tinyeditor](https://github.com/amidesfahani/filament-tinyeditor) installed (a version with
`mediaPicker()`), the library is its media picker, and the store for images pasted or dropped into the editor:

```php
use AmidEsfahani\FilamentTinyEditor\TinyEditor;
use Mizbanha\FilamentMediaLibrary\TinyEditor\MediaLibraryAttachmentProvider;
use Mizbanha\FilamentMediaLibrary\TinyEditor\MediaLibraryPicker;

TinyEditor::make('body')
    ->mediaPicker(MediaLibraryPicker::make()->conversion('large'))
    ->fileAttachmentProvider(MediaLibraryAttachmentProvider::make());
```

- `MediaLibraryPicker` adds a **Media library** toolbar button (several files at once: images with their alt
  text in the current language, other files as links) and a browse button to TinyMCE's image, media and link
  dialogs. `->acceptedTypes(['image/*'])` limits what can be chosen; `->conversion('large')` inserts images at a
  conversion instead of the original. The button only shows for people who may browse the library, on panel pages.
- `MediaLibraryAttachmentProvider` stores uploaded images as library items (`->folder($id)` picks the folder),
  with the library's checks: the `create` policy, the folder's access rules and the upload security checks. An
  image already in the library is reused. Removing an image from the text never deletes the library item.
- The content keeps the file's URL. For private files that is a signed link that expires
  (`private.url_ttl`), so use public files in editor content. Files used only inside editor HTML are not counted
  as used by the library.
