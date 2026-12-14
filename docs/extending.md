# Events & custom actions

## Events

All carry `$event->media`, `$event->userId`, `$event->changes`, `$event->folderId`.

| Event | When |
|---|---|
| `MediaUploading` | before storing — `$event->reject('reason')` refuses the file |
| `MediaUploaded` | a file was added |
| `MediaUpdated` | details saved (`changes.fields`) |
| `MediaReplaced` | the file behind a record changed (replace, edit, restore) |
| `MediaDeleted` | trashed, or deleted for good (`changes.force`) |
| `MediaRestored` | back from the trash, or a version restored |
| `MediaMoved` | to another folder (`changes.from`, `changes.to`) |
| `ConversionsGenerated` | thumbnails and sizes are ready |
| `FolderChanged` | created, renamed, moved, deleted, access changed (`changes.action`) |

```php
Event::listen(MediaUploaded::class, fn ($e) => Cdn::warm(MediaLibrary::url($e->media)));
```

## Custom actions

```php
use Mizbanha\FilamentMediaLibrary\Support\MediaAction;

MediaLibraryPlugin::make()->actions([
    MediaAction::make('alt-ai')
        ->label('Suggest alt text')->icon('heroicon-m-sparkles')
        ->bulk()                                  // also on selections
        ->requiresConfirmation()
        ->visible(fn () => auth()->user()->can('use-ai'))
        ->action(function (Collection $media) {
            foreach ($media as $file) { /* … */ }
            return 'Alt text suggested for '.$media->count().' files';
        }),
]);
```

Each record is checked against the policy's `update` (or `->authorize('view')`).

## Other seams

- `storer` — how a record is created; `filename` — a callable naming files; `directory` tokens.
- `date_formatter` — e.g. a Jalali formatter; `translations.locales` — a callable.
- `security.scanner` — your virus scanner.
- `tenancy.resolver` — your tenant.
- `usage.settings` — ids kept in a key/value settings table count as used.
- Views and translations are publishable (`media-library-views`, `media-library-translations`).
