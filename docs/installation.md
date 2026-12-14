# Installation

```bash
composer require mizbanha/filament-media-library
php artisan media-library:install
```

The installer asks where library records live ([storage modes](./modes)), writes `config/media-library.php`,
runs the migrations and links the public disk. Non-interactive:

```bash
php artisan media-library:install --mode=native
php artisan media-library:install --mode=custom --model="App\Models\Media"
php artisan media-library:install --mode=spatie
```

The plugin attaches itself to every Filament panel. Register it yourself only to configure it:

```php
use Mizbanha\FilamentMediaLibrary\MediaLibraryPlugin;

$panel->plugin(
    MediaLibraryPlugin::make()
        ->widget()                 // dashboard overview
        ->actions([ /* MediaAction::make(...) */ ])
);
```

## Permissions

Everything goes through the media model's policy: `viewAny` (open the library), `view`, `create` (upload, new
folders), `update` (edit, move, tag, replace), `delete`, `deleteAny` (bulk delete, empty trash, audit log).
Without a policy, Laravel denies — define one, or `Gate::before` for admins.

## Thumbnails need a queue worker

Conversions run on the queue. Keep `php artisan queue:work` running, or set `'conversions_queue' => 'sync'`
to make them during the request.

## Check the setup

```bash
php artisan media-library:doctor
```

lists the model, tables, optional columns, disks (written to and read back), image driver and formats, queue,
ffmpeg, Imagick, ZipArchive, the virus scanner and tenancy — and says what is switched off because something
is missing.

## Install into a project without committing anything

The package lives in the project but is kept out of git, and is installed through a local composer manifest so
`composer.json` / `composer.lock` stay untouched.

1. Copy the package to `packages/mizbanha/filament-media-library` in the project.
2. Keep it local: add to `.git/info/exclude` (not `.gitignore`, which is committed):
   ```
   /packages/
   /composer.local.json
   /composer.local.lock
   /config/media-library.php
   ```
3. Create the local manifest from the real one and install only this package:
   ```bash
   php -r '$c=json_decode(file_get_contents("composer.json"),true);
     $c["repositories"][]=["type"=>"path","url"=>"packages/mizbanha/filament-media-library","options"=>["symlink"=>true]];
     $c["require"]["mizbanha/filament-media-library"]="*@dev";
     file_put_contents("composer.local.json", json_encode($c, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");'
   cp composer.lock composer.local.lock
   COMPOSER=composer.local.json composer update mizbanha/filament-media-library --no-scripts
   php artisan package:discover
   php artisan migrate
   ```
   Windows PowerShell: `$env:COMPOSER='composer.local.json'; composer update mizbanha/filament-media-library --no-scripts; Remove-Item Env:COMPOSER`.
4. Create `config/media-library.php` for the project ([configuration](./configuration)).

A plain `composer install` (using the real `composer.json`) removes the package from `vendor/`. Run step 3 again
afterwards.

`tests/Host` holds a compatibility suite run from inside a host application:
`php artisan test packages/mizbanha/filament-media-library/tests/Host`.
