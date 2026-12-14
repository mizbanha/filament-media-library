<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\ImageProcessor;
use Throwable;

/** php artisan media-library:doctor — what works, what is off, and why. */
final class DoctorCommand extends Command
{
    protected $signature = 'media-library:doctor';

    protected $description = 'Check the media library setup: model, tables, disks, image driver, queue and tools';

    private int $problems = 0;

    public function handle(ImageProcessor $images): int
    {
        $model = MediaLibrary::model();
        $this->row('Media model', class_exists($model), $model);
        $this->row('Media table', MediaLibrary::schema()->hasTable(MediaLibrary::table()), MediaLibrary::table());

        foreach (['folders', 'tags', 'taggables', 'mediables', 'versions', 'audits', 'folder_members'] as $key) {
            $this->row('Table '.$key, MediaLibrary::schema()->hasTable(MediaLibrary::tableName($key)), MediaLibrary::tableName($key), required: false);
        }

        if (config('media-library.tags.enabled', true)) {
            $this->row('Tags', MediaLibrary::tags()->available(), 'driver: '.config('media-library.tags.driver', 'native'), required: false);
        }

        foreach (['uuid', 'checksum', 'focal_x', 'conversions', 'curations', 'version', 'visibility', 'license', 'deleted_at', 'tenant_id'] as $column) {
            $this->row("Column {$column}", MediaLibrary::hasColumn($column), $column === 'deleted_at' && ! MediaLibrary::usesSoftDeletes() ? 'model lacks SoftDeletes: no trash' : '', required: false);
        }

        foreach (array_unique([(string) config('media-library.disk'), (string) config('media-library.private.disk')]) as $disk) {
            $ok = false;

            try {
                $probe = '.media-library-doctor-'.uniqid();
                Storage::disk($disk)->put($probe, 'ok');
                $ok = Storage::disk($disk)->get($probe) === 'ok';
                Storage::disk($disk)->delete($probe);
            } catch (Throwable $e) {
                $this->line('    '.$e->getMessage());
            }

            $this->row("Disk {$disk} writable", $ok, (string) config("filesystems.disks.{$disk}.driver"));
        }

        try {
            $driver = str_contains(get_class($images->manager()->driver), 'Imagick') ? 'Imagick' : 'GD';
            $this->row('Image driver', true, $driver.' — writes: '.implode(', ', $images->availableFormats()));
        } catch (Throwable $e) {
            $this->row('Image driver', false, $e->getMessage());
        }

        $queue = (string) config('queue.default');
        $this->row('Queue', true, $queue === 'sync' ? 'sync (conversions run during the request)' : "{$queue} — keep a worker running for thumbnails");

        $ffmpeg = Process::run([(string) config('media-library.ffmpeg.ffmpeg', 'ffmpeg'), '-version'])->successful();
        $this->row('ffmpeg (video posters)', $ffmpeg, $ffmpeg ? '' : 'videos get no poster; install ffmpeg or set FFMPEG_BINARY', required: false);
        $this->row('Imagick (server PDF thumbnails)', extension_loaded('imagick'), extension_loaded('imagick') ? '' : 'PDF thumbnails are made in the browser instead', required: false);
        $this->row('ZipArchive (zip checks)', class_exists(\ZipArchive::class), '', required: false);
        $this->row('Virus scanner', filled(config('media-library.security.scanner')), (string) (config('media-library.security.scanner') ?: 'none configured'), required: false);
        $this->row('Tenancy', true, MediaLibrary::tenancyEnabled() ? 'on' : 'off');
        $this->row('public/storage link', file_exists(public_path('storage')), '', required: false);

        $this->newLine();
        $this->problems === 0 ? $this->info('All required checks passed.') : $this->error("{$this->problems} required check(s) failed.");

        return $this->problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function row(string $label, bool $ok, string $detail = '', bool $required = true): void
    {
        if (! $ok && $required) {
            $this->problems++;
        }

        $mark = $ok ? '<fg=green>✔</>' : ($required ? '<fg=red>✘</>' : '<fg=yellow>–</>');
        $this->line(sprintf('  %s %-34s %s', $mark, $label, $detail));
    }
}
