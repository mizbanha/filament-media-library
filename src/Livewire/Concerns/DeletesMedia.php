<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Mizbanha\FilamentMediaLibrary\Events\MediaDeleted;
use Mizbanha\FilamentMediaLibrary\Events\MediaRestored;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Throwable;

/**
 * Deleting never breaks a page: a file something still uses is refused (and
 * the places named). With a trash, deleting moves files there first; they
 * are restored from it or deleted for good (and emptied after trash.days).
 */
trait DeletesMedia
{
    public function deleteMedia(int $id): void
    {
        $media = MediaLibrary::query()->findOrFail($id);
        Gate::authorize('delete', $media);

        $usage = MediaUsage::describe($media);

        if ($usage !== []) {
            $this->toastError(trans('media-library::media-library.errors.in_use', ['where' => implode('، ', $usage)]));

            return;
        }

        if (! $this->remove($media)) {
            $this->toastError(trans('media-library::media-library.errors.delete_failed'));

            return;
        }

        $this->selected = array_values(array_diff($this->selected, [$id]));

        if ($this->detailId === $id) {
            $this->detailId = null;
        }

        $this->toastSuccess(trans(MediaLibrary::trashEnabled() ? 'media-library::media-library.flash.trashed' : 'media-library::media-library.flash.deleted'));
    }

    /** Delete the selection; files in use are skipped and reported, never forced. */
    public function deleteSelected(): void
    {
        $deleted = 0;
        $kept = [];

        foreach (MediaLibrary::query()->whereKey($this->selected)->get() as $media) {
            Gate::authorize('delete', $media);

            if (MediaUsage::isUsed($media)) {
                $kept[] = MediaLibrary::label($media);

                continue;
            }

            $deleted += $this->remove($media) ? 1 : 0;
        }

        $this->selected = [];

        if ($deleted > 0) {
            $this->toastSuccess(trans_choice('media-library::media-library.flash.deleted_many', $deleted, ['count' => $deleted]));
        }

        if ($kept !== []) {
            $this->toastError(trans('media-library::media-library.errors.some_in_use', ['files' => implode('، ', $kept)]));
        }
    }

    /** @param  list<int>|null  $ids */
    public function restoreMedia(?array $ids = null): void
    {
        abort_unless(MediaLibrary::trashEnabled(), 403);
        $restored = 0;

        foreach (MediaLibrary::query()->onlyTrashed()->whereKey($ids ?? $this->selected)->get() as $media) {
            Gate::authorize('delete', $media);
            $media->restore();
            event(new MediaRestored($media, $this->userId()));
            $restored++;
        }

        $this->selected = [];
        $this->detailId = null;
        $this->toastSuccess(trans_choice('media-library::media-library.trash.restored', $restored, ['count' => $restored]));
    }

    /** @param  list<int>|null  $ids */
    public function forceDeleteMedia(?array $ids = null): void
    {
        abort_unless(MediaLibrary::trashEnabled(), 403);
        $deleted = 0;
        $kept = [];

        foreach (MediaLibrary::query()->onlyTrashed()->whereKey($ids ?? $this->selected)->get() as $media) {
            Gate::authorize('delete', $media);

            if (MediaUsage::isUsed($media)) {
                $kept[] = MediaLibrary::label($media);

                continue;
            }

            $media->forceDelete();
            event(new MediaDeleted($media, $this->userId(), ['force' => true]));
            $deleted++;
        }

        $this->selected = [];
        $this->detailId = null;
        $this->toastSuccess(trans_choice('media-library::media-library.flash.deleted_many', $deleted, ['count' => $deleted]));

        if ($kept !== []) {
            $this->toastError(trans('media-library::media-library.errors.some_in_use', ['files' => implode('، ', $kept)]));
        }
    }

    public function emptyTrash(): void
    {
        abort_unless(MediaLibrary::trashEnabled(), 403);
        Gate::authorize('deleteAny', MediaLibrary::model());

        $this->forceDeleteMedia(MediaLibrary::query()->onlyTrashed()->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /** Into the trash when there is one, otherwise gone (file and all). */
    private function remove(Model $media): bool
    {
        try {
            // A soft-deleting model with the trash switched off: delete for real.
            MediaLibrary::usesSoftDeletes() && ! MediaLibrary::trashEnabled() ? $media->forceDelete() : $media->delete();
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        event(new MediaDeleted($media, $this->userId(), ['force' => ! MediaLibrary::trashEnabled(), 'name' => MediaLibrary::label($media)]));

        return true;
    }
}
