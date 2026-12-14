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
