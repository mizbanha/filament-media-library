# Collections on any model

No pivot table of your own: one `mediables` table joins library files to any record, in named, ordered collections.

```php
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;

class Product extends Model
{
    use HasMediaLibrary;

    public function registerMediaCollections(): void
    {
        $this->mediaCollection('cover')->single()->accepts('image/*')->fallbackUrl('/img/placeholder.webp');
        $this->mediaCollection('gallery')->accepts('image/*')->max(12)
            ->conversion('card', 600, 400);            // rendered on the fly, signed and cached
        $this->mediaCollection('manuals')->accepts('application/pdf');
    }
}
```

```php
$product->attachMedia([4, 9], 'gallery', ['note' => 'from import']); // appended, duplicates skipped
$product->syncMedia([9, 4], 'gallery');                             // exactly these, in this order
$product->detachMedia(4, 'gallery');
$product->getMedia('gallery');                                      // Collection of media, ordered
$product->getFirstMedia('cover');
$product->getFirstMediaUrl('cover', 'thumb');                       // conversion → crop → collection size → original
```

Rules (`single`, `accepts`, `max`) apply to code and to `MediaPickerField::make('gallery')->collection('gallery')`.
Eager-load with `->with('libraryMedia')`.

A file attached anywhere counts as **used**: the library will not delete it, and its details say where it is used.
Deleting the record removes its attachments, never the files.
