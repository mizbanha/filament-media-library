# Tables & infolists

## MediaColumn

```php
use Mizbanha\FilamentMediaLibrary\Tables\MediaColumn;

MediaColumn::make('image_id')->circular()->size(48);
MediaColumn::make('gallery')->collection('gallery')->stacked()->limit(4);
MediaColumn::make('file_id')->showName();          // name, type and size next to it
MediaColumn::make('cover_id')->conversion('medium');
```

The state may be an id, a JSON list of ids, a relationship returning media records, or a collection. Images show
their thumbnail (a large preview on hover); PDFs and videos their poster; other files a type badge. Clicking opens
the file. Thumbnails of a page of rows are loaded in one query.

## MediaEntry

```php
use Mizbanha\FilamentMediaLibrary\Infolists\MediaEntry;

MediaEntry::make('image_id');
MediaEntry::make('gallery')->collection('gallery')->gridColumns(4);
MediaEntry::make('documents')->collection('documents')->pdfHeight(600);
```

Images in a grid that opens a keyboard-friendly lightbox, PDFs inline, videos and audio in players, other files as
download cards. `showDetails(false)` hides names and alt text.
