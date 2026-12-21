<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\TinyEditor;

use AmidEsfahani\FilamentTinyEditor\FileAttachmentProviders\Contracts\FileAttachmentProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;
use Mizbanha\FilamentMediaLibrary\Support\UploadRejected;

/**
 * Images pasted, dropped or uploaded in amidesfahani/filament-tinyeditor become library items. The editor keeps
 * each item's id in the image's data-id; an image already in the library is reused, not stored twice.
 *
 *   TinyEditor::make('content')->fileAttachmentProvider(MediaLibraryAttachmentProvider::make()->folder($id))
 */
final class MediaLibraryAttachmentProvider implements FileAttachmentProvider
{
    private mixed $field = null;

    private ?int $folderId = null;

    public static function make(): self
    {
        return new self;
    }

    public function folder(?int $folderId): self
    {
        $this->folderId = $folderId;

        return $this;
    }

    public function attribute($attribute): static
    {
        $this->field = $attribute;

        return $this;
    }

    public function getFileAttachmentUrl(mixed $file): ?string
    {
        $media = MediaLibrary::resolve($file);

        return $media === null ? null : MediaLibrary::url($media);
    }

    public function saveUploadedFileAttachment(TemporaryUploadedFile $file): mixed
    {
        if (Gate::denies('create', MediaLibrary::model()) || ! app(FolderAccess::class)->canUpload($this->folderId)) {
            $this->reject(trans('media-library::media-library.errors.forbidden'));
        }

        try {
            $title = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $isTranslatable = MediaLibrary::isTranslatable(new (MediaLibrary::model()), 'title');

            $media = MediaLibrary::store(
                $file,
                ['title' => $isTranslatable ? [app()->getLocale() => $title] : $title, 'is_active' => true],
                auth()->id() === null ? null : (int) auth()->id(),
                $this->folderId,
            );
        } catch (UploadRejected $e) {
            if ($e->duplicateOf !== null && ($existing = MediaLibrary::resolve($e->duplicateOf)) !== null && MediaLibrary::canView($existing)) {
                return $existing->getKey();
            }

            $this->reject($e->getMessage());
        }

        return $media->getKey();
    }

    public function getDefaultFileAttachmentVisibility(): ?string
    {
        return null;
    }

    public function isExistingRecordRequiredToSaveNewFileAttachments(): bool
    {
        return false;
    }

    public function cleanUpFileAttachments(array $exceptIds): void
    {
        // Library items outlive the content: other records may use them, and the library decides when to delete.
    }

    private function reject(string $message): never
    {
        $statePath = is_object($this->field) && method_exists($this->field, 'getStatePath') ? $this->field->getStatePath() : 'content';

        throw ValidationException::withMessages([$statePath => $message]);
    }
}
