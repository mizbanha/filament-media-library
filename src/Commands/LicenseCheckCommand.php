<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Commands;

use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * php artisan media-library:licenses (scheduled daily) — tells whoever
 * uploaded a file that its licence runs out within `license.warn_days`, in
 * Filament's notification bell (database notifications).
 */
final class LicenseCheckCommand extends Command
{
    protected $signature = 'media-library:licenses';

    protected $description = 'Notify uploaders of licences about to expire';

    public function handle(): int
    {
        if (! MediaLibrary::licenseEnabled() || ! MediaLibrary::hasColumn('license_expires_at')) {
            $this->line('Licences are off.');

            return self::SUCCESS;
        }

        $soon = MediaLibrary::model()::query()
            ->whereNotNull('license_expires_at')
            ->whereDate('license_expires_at', '>=', now()->toDateString())
            ->whereDate('license_expires_at', '<=', now()->addDays((int) config('media-library.license.warn_days', 14))->toDateString())
            ->get();

        $canNotify = Schema::hasTable('notifications');
        $sent = 0;

        foreach ($soon->groupBy('created_by') as $userId => $items) {
            $user = $userId ? MediaLibrary::userModel()::query()->find($userId) : null;

            if ($user === null || ! $canNotify || ! method_exists($user, 'notify')) {
                continue;
            }

            try {
                Notification::make()
                    ->warning()
                    ->title(trans('media-library::media-library.license.expiring_title', ['count' => $items->count()]))
                    ->body($items->map(fn ($m): string => MediaLibrary::label($m).' — '.MediaLibrary::formatDate($m->getAttribute('license_expires_at')))->implode("\n"))
                    ->sendToDatabase($user);
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info("{$soon->count()} licence(s) expiring soon; {$sent} uploader(s) notified.");

        return self::SUCCESS;
    }
}
