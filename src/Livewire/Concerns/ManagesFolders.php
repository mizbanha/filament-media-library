<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Mizbanha\FilamentMediaLibrary\Events\FolderChanged;
use Mizbanha\FilamentMediaLibrary\Events\MediaMoved;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolderMember;
use Mizbanha\FilamentMediaLibrary\Support\FolderAccess;

/** Folders: opening (with access and passwords), creating, renaming, moving, deleting, access rules. */
trait ManagesFolders
{
    public ?int $folderId = null;

    /** A password folder that was asked for and is waiting for its password. */
    public ?int $lockedFolder = null;

    public function openFolder(?int $id): void
    {
        if ($id !== null && (! MediaLibrary::foldersEnabled() || ! MediaFolder::query()->whereKey($id)->exists())) {
            $id = null;
        }

        // A field locked to a folder only browses inside it.
        if (($lock = $this->constraints['folder'] ?? null) !== null && ($this->constraints['lock_folder'] ?? false)
            && ($id === null || ! MediaFolder::query()->findOrFail((int) $lock)->containsOrIs($id))) {
            $id = (int) $lock;
        }

        $access = $this->access();

        if ($id !== null && $access->needsPassword($id)) {
            $this->lockedFolder = $id;

            return;
        }

        if ($id !== null && ! $access->canView($id)) {
            $this->toastError(trans('media-library::media-library.errors.forbidden'));

            return;
        }

        $this->lockedFolder = null;
        $this->folderId = $id;
        $this->search = '';
        $this->trash = false;
        $this->limit = $this->pageSize();
    }

    public function unlockFolder(string $password): void
    {
        if ($this->lockedFolder === null) {
            return;
        }

        $key = 'media-library-unlock:'.(auth()->id() ?? request()->ip()).':'.$this->lockedFolder;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->toastError(trans('media-library::media-library.access.too_many_attempts', ['seconds' => RateLimiter::availableIn($key)]));

            return;
        }

        if (! $this->access()->unlock($this->lockedFolder, $password)) {
            RateLimiter::hit($key, 60);
            $this->toastError(trans('media-library::media-library.access.wrong_password'));

            return;
        }

        RateLimiter::clear($key);

        $this->openFolder($this->lockedFolder);
    }

    /** @return Collection<int, MediaFolder> */
    #[Computed]
    public function folders(): Collection
    {
        if (filled($this->search) || $this->trash || ! MediaLibrary::foldersEnabled()) {
            return new Collection;
        }

        $access = $this->access();

        $folders = MediaFolder::query()
            ->where('parent_id', $this->folderId)
            ->withCount('children')
            ->orderBy('name')
            ->get()
            ->filter(fn (MediaFolder $folder): bool => $access->canView($folder->id) || $access->needsPassword($folder->id))
            ->values();

        // File counts for every folder shown, in one query.
        $counts = $folders->isEmpty() ? [] : MediaLibrary::query()
            ->whereIn('folder_id', $folders->modelKeys())
            ->selectRaw('folder_id, count(*) as aggregate')
            ->groupBy('folder_id')
            ->pluck('aggregate', 'folder_id')
            ->all();

        return $folders->each(function (MediaFolder $folder) use ($counts, $access): void {
            $folder->setAttribute('media_count', (int) ($counts[$folder->id] ?? 0));
            $folder->setAttribute('locked', $access->needsPassword($folder->id));
            $folder->setAttribute('rule', $access->effective($folder->id)?->visibility ?? 'public');
        });
    }

    /** @return list<MediaFolder> */
    #[Computed]
    public function breadcrumb(): array
    {
        return $this->folderId === null ? [] : (MediaFolder::query()->find($this->folderId)?->ancestry() ?? []);
    }

    /**
     * Every folder this person may see, as an indented list: the sidebar tree
     * (collapsible) and the "move to" lists.
     *
     * @return list<array{id: int, parent: int|null, name: string, depth: int, children: bool, rule: string}>
     */
    #[Computed]
    public function folderTree(): array
    {
        if (! MediaLibrary::foldersEnabled()) {
            return [];
        }

        $access = $this->access();
        $all = MediaFolder::query()->orderBy('name')->get(['id', 'parent_id', 'name', 'visibility'])->groupBy('parent_id');
        $out = [];

        $walk = function (?int $parent, int $depth) use (&$walk, &$out, $all, $access): void {
            foreach ($all->get($parent ?? '', collect()) as $folder) {
                if (! $access->canView((int) $folder->id) && ! $access->needsPassword((int) $folder->id)) {
                    continue;
                }

                $out[] = [
                    'id' => (int) $folder->id,
                    'parent' => $parent,
                    'name' => (string) $folder->name,
                    'depth' => $depth,
                    'children' => $all->has($folder->id),
                    'rule' => $access->effective((int) $folder->id)?->visibility ?? 'public',
                ];

                if ($depth < 20) {
                    $walk((int) $folder->id, $depth + 1);
                }
            }
        };

        $walk(null, 0);

        return $out;
    }

    public function createFolder(string $name): void
    {
        abort_unless(MediaLibrary::foldersEnabled(), 403);
        Gate::authorize('create', MediaLibrary::model());

        if (! $this->access()->canManage($this->folderId) && ! $this->access()->canUpload($this->folderId)) {
            $this->toastError(trans('media-library::media-library.errors.forbidden'));

            return;
        }

        $name = $this->cleanName($name);

        if ($name === null) {
            return;
        }

        if ($this->folderNameTaken($name, $this->folderId)) {
            $this->toastError(trans('media-library::media-library.errors.folder_exists'));

            return;
        }

        $folder = MediaFolder::query()->create([
            'parent_id' => $this->folderId,
            'name' => $name,
            'created_by' => auth()->id(),
        ]);

        $this->access()->flush();
        event(new FolderChanged(null, $this->userId(), ['action' => 'created', 'name' => $name], (int) $folder->id));
        $this->toastSuccess(trans('media-library::media-library.flash.folder_created'));
    }

    public function renameFolder(int $id, string $name): void
    {
        abort_unless(MediaLibrary::foldersEnabled(), 403);
        Gate::authorize('create', MediaLibrary::model());
        $this->authorizeFolder($id);

        $folder = MediaFolder::query()->findOrFail($id);
        $name = $this->cleanName($name);

        if ($name === null) {
            return;
        }

        if ($this->folderNameTaken($name, $folder->parent_id, $id)) {
            $this->toastError(trans('media-library::media-library.errors.folder_exists'));

            return;
        }

        $old = $folder->name;
        $folder->update(['name' => $name]);
        event(new FolderChanged(null, $this->userId(), ['action' => 'renamed', 'from' => $old, 'to' => $name], $id));
        $this->toastSuccess(trans('media-library::media-library.flash.folder_renamed'));
    }

    /** Only an empty folder can go — nothing is ever deleted implicitly. */
    public function deleteFolder(int $id): void
    {
        abort_unless(MediaLibrary::foldersEnabled(), 403);
        Gate::authorize('deleteAny', MediaLibrary::model());
        $this->authorizeFolder($id);

        $folder = MediaFolder::query()->withCount('children')->findOrFail($id);
        $files = MediaLibrary::query()->where('folder_id', $id)->count();
        $trashed = MediaLibrary::trashEnabled() ? MediaLibrary::query()->onlyTrashed()->where('folder_id', $id)->count() : 0;

        if ($files > 0 || $folder->children_count > 0) {
            $this->toastError(trans('media-library::media-library.errors.folder_not_empty'));

            return;
        }

        // Trashed files keep their place: they fall back to the root.
        if ($trashed > 0) {
            MediaLibrary::query()->onlyTrashed()->where('folder_id', $id)->update(['folder_id' => null]);
        }

        $parent = $folder->parent_id;
        $name = $folder->name;
        $folder->delete();
        $this->access()->flush();

        if ($this->folderId === $id) {
            $this->folderId = $parent;
        }

        event(new FolderChanged(null, $this->userId(), ['action' => 'deleted', 'name' => $name], $id));
        $this->toastSuccess(trans('media-library::media-library.flash.folder_deleted'));
    }

    /**
     * Move files (the selection, or the given ones) into a folder.
     *
     * @param  list<int>|null  $ids
     */
    public function moveTo(?int $folderId, ?array $ids = null): void
    {
        abort_unless(MediaLibrary::foldersEnabled(), 403);

        $ids = array_map('intval', $ids ?? $this->selected);

        if ($ids === []) {
            return;
        }

        if ($folderId !== null && ! MediaFolder::query()->whereKey($folderId)->exists()) {
            return;
        }

        if (! $this->access()->canUpload($folderId)) {
            $this->toastError(trans('media-library::media-library.errors.forbidden'));

            return;
        }

        foreach (MediaLibrary::query()->whereKey($ids)->get() as $media) {
            Gate::authorize('update', $media);
            $from = $media->getAttribute('folder_id');
            // forceFill: folder_id is the package's column, not in the host's $fillable.
            $media->forceFill(['folder_id' => $folderId])->save();
            event(new MediaMoved($media, $this->userId(), ['from' => $from, 'to' => $folderId]));
        }

        if ($this->manage) {
            $this->selected = [];
        }

        $this->toastSuccess(trans_choice('media-library::media-library.flash.moved', count($ids), ['count' => count($ids)]));
    }

    public function moveFolder(int $id, ?int $parentId): void
    {
        abort_unless(MediaLibrary::foldersEnabled(), 403);
        Gate::authorize('create', MediaLibrary::model());
        $this->authorizeFolder($id);

        $folder = MediaFolder::query()->findOrFail($id);

        if ($parentId !== null && $folder->containsOrIs($parentId)) {
            $this->toastError(trans('media-library::media-library.errors.folder_into_itself'));

            return;
        }

        if ($this->folderNameTaken($folder->name, $parentId, $id)) {
            $this->toastError(trans('media-library::media-library.errors.folder_exists'));

            return;
        }

        $folder->update(['parent_id' => $parentId]);
        $this->access()->flush();
        event(new FolderChanged(null, $this->userId(), ['action' => 'moved', 'to' => $parentId], $id));
        $this->toastSuccess(trans('media-library::media-library.flash.folder_moved'));
    }

    // ------------------------------------------------------------------
    // Access rules
    // ------------------------------------------------------------------

    /** @return array{visibility: string, has_password: bool, members: list<array{user_id: int|null, role: string|null, permission: string}>} */
    public function folderAccess(int $id): array
    {
        $this->authorizeFolder($id);
        $folder = MediaFolder::query()->findOrFail($id);

        return [
            'visibility' => (string) ($folder->visibility ?: 'inherit'),
            'has_password' => filled($folder->password),
            'members' => MediaFolderMember::query()->where('folder_id', $id)->get(['user_id', 'role', 'permission'])
                ->map(fn ($m): array => ['user_id' => $m->user_id, 'role' => $m->role, 'permission' => $m->permission])->all(),
        ];
    }

    /**
     * @param  list<array{user_id?: int|string|null, role?: string|null, permission?: string}>  $members
     */
    public function saveFolderAccess(int $id, string $visibility, ?string $password = null, array $members = []): void
    {
        abort_unless(FolderAccess::enabled(), 403);
        $this->authorizeFolder($id);

        if (! in_array($visibility, MediaFolder::VISIBILITIES, true)) {
            return;
        }

        $folder = MediaFolder::query()->findOrFail($id);

        if ($visibility === 'password' && blank($password) && blank($folder->password)) {
            $this->toastError(trans('media-library::media-library.access.password_required'));

            return;
        }

        $folder->forceFill([
            'visibility' => $visibility,
            'password' => $visibility === 'password' ? (filled($password) ? Hash::make((string) $password) : $folder->password) : null,
        ])->save();

        MediaFolderMember::query()->where('folder_id', $id)->delete();

        if ($visibility === 'members') {
            foreach ($members as $member) {
                $userId = isset($member['user_id']) && is_numeric($member['user_id']) ? (int) $member['user_id'] : null;
                $role = isset($member['role']) && filled($member['role']) ? mb_substr(trim((string) $member['role']), 0, 64) : null;

                if ($userId === null && $role === null) {
                    continue;
                }

                MediaFolderMember::query()->create([
                    'folder_id' => $id,
                    'user_id' => $userId,
                    'role' => $role,
                    'permission' => in_array($member['permission'] ?? 'view', ['view', 'upload', 'manage'], true) ? $member['permission'] : 'view',
                ]);
            }
        }

        $this->access()->flush();
        event(new FolderChanged(null, $this->userId(), ['action' => 'access', 'visibility' => $visibility], $id));
        $this->toastSuccess(trans('media-library::media-library.access.saved'));
    }

    /** @return list<array{id: int, name: string}> */
    #[Computed]
    public function assignableUsers(): array
    {
        try {
            return MediaLibrary::userModel()::query()->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function authorizeFolder(int $id): void
    {
        abort_unless($this->access()->canManage($id), 403);
    }

    protected function access(): FolderAccess
    {
        return app(FolderAccess::class);
    }

    /** A tidy folder name, or null (with the reason shown) when it is not usable. */
    protected function cleanName(string $name): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if ($name === '' || mb_strlen($name) > 120 || preg_match('#[\\\\/<>]#', $name) || str_starts_with($name, '.')) {
            $this->toastError(trans('media-library::media-library.errors.folder_name'));

            return null;
        }

        return $name;
    }

    protected function folderNameTaken(string $name, ?int $parentId, ?int $ignoreId = null): bool
    {
        return MediaFolder::query()
            ->where('parent_id', $parentId)
            ->where('name', $name)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
