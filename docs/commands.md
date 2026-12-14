# Commands

| Command | |
|---|---|
| `media-library:install [--mode=native\|custom\|spatie] [--model=] [--no-migrate] [--force]` | config, migrations, storage link |
| `media-library:doctor` | checks the setup and explains what is off |
| `media-library:regenerate [ids…] [--missing]` | rebuild conversions, sizes and posters |
| `media-library:prune` | empty old trash, drop abandoned chunked uploads and auto folders left empty (scheduled daily) |
| `media-library:licenses` | notify uploaders of licences about to expire (scheduled at 08:00, Filament database notifications) |
| `media-library:sources [--migrate]` | list the library sources; create the tables of those that have their own |
| `media-library:sync {source}` | read a disk source's whole disk into its index |
| `media-library:tags-migrate --to=spatie\|native` | copy tags and taggings between the native tables and spatie/laravel-tags |

Scheduling is automatic (`'schedule' => false` to manage it yourself). Publishable tags: `media-library-config`,
`media-library-migrations`, `media-library-views`, `media-library-translations`.
