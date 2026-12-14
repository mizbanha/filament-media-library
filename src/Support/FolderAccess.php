<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolderMember;

/**
 * Who may see, upload to and manage each folder — on top of the media
 * model's policy, never instead of it.
 *
 * A folder's rule is its own visibility, or its nearest ancestor's when it
 * says `inherit` (the root is public):
 *   public   — everyone who can use the library
 *   members  — listed users and roles (view < upload < manage)
 *   private  — only whoever created it
 *   password — anyone who enters the password (remembered for the session)
 * The creator of a folder and anyone passing the `media-library.bypass-folder-access`
 * gate (super admins via Gate::before) always have full access.
 */
final class FolderAccess
{
    private const LEVELS = ['view' => 1, 'upload' => 2, 'manage' => 3];

    /** @var array<int, MediaFolder>|null */
    private ?array $folders = null;

    /** @var array<int, list<MediaFolderMember>>|null */
    private ?array $members = null;

    /** @var array<string, bool> */
    private array $cache = [];

    public static function enabled(): bool
    {
        return (bool) config('media-library.folder_access.enabled', true)
            && MediaLibrary::foldersEnabled()
            && MediaLibrary::schema()->hasColumn(MediaLibrary::tableName('folders'), 'visibility');
    }

    public function canView(?int $folderId, ?Authenticatable $user = null): bool
    {
        return $this->allows($folderId, 'view', $user);
    }

    public function canUpload(?int $folderId, ?Authenticatable $user = null): bool
    {
        return $this->allows($folderId, 'upload', $user);
    }

    public function canManage(?int $folderId, ?Authenticatable $user = null): bool
    {
        return $this->allows($folderId, 'manage', $user);
    }

    /** Folders (and so the files in them) this user may not see. @return list<int> */
    public function hiddenFolderIds(?Authenticatable $user = null): array
    {
        if (! self::enabled()) {
            return [];
        }

        return array_values(array_filter(
            array_keys($this->folders()),
            fn (int $id): bool => ! $this->canView($id, $user),
        ));
    }

    /** The rule that decides for this folder: its own, or an ancestor's. */
    public function effective(?int $folderId): ?MediaFolder
    {
        $folders = $this->folders();
        $guard = 0;

        while ($folderId !== null && isset($folders[$folderId]) && $guard++ < 50) {
            $folder = $folders[$folderId];

            if (($folder->visibility ?? 'inherit') !== 'inherit') {
                return $folder;
            }

            $folderId = $folder->parent_id;
        }

        return null;
    }

    public function needsPassword(?int $folderId, ?Authenticatable $user = null): bool
    {
        $rule = $this->effective($folderId);

        return $rule !== null && $rule->visibility === 'password' && ! $this->bypasses($rule, $user) && ! $this->unlocked($rule->id);
    }

    public function unlock(int $folderId, string $password): bool
    {
        $rule = $this->effective($folderId);

        if ($rule === null || $rule->visibility !== 'password' || ! is_string($rule->password)
            || ! password_verify($password, $rule->password)) {
            return false;
        }

        session()->put('media-library.unlocked.'.$rule->id, true);
        $this->cache = [];

        return true;
    }

    public function flush(): void
    {
        $this->folders = null;
        $this->members = null;
        $this->cache = [];
    }

    private function allows(?int $folderId, string $level, ?Authenticatable $user): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $user ??= auth()->user();
        $key = ($folderId ?? 'root').'|'.$level.'|'.($user?->getAuthIdentifier() ?? 'guest');

        return $this->cache[$key] ??= $this->decide($folderId, $level, $user);
    }

    private function decide(?int $folderId, string $level, ?Authenticatable $user): bool
    {
        $rule = $this->effective($folderId);

        if ($rule === null || $rule->visibility === 'public' || $this->bypasses($rule, $user)) {
            return true;
        }

        return match ($rule->visibility) {
            'private' => false,
            'password' => $this->unlocked($rule->id),
            'members' => $this->memberLevel($rule->id, $user) >= self::LEVELS[$level],
            default => true,
        };
    }

    private function bypasses(MediaFolder $rule, ?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        return (int) $rule->created_by === (int) $user->getAuthIdentifier()
            || Gate::forUser($user)->allows('media-library.bypass-folder-access');
    }

    private function unlocked(int $folderId): bool
    {
        return (bool) session()->get('media-library.unlocked.'.$folderId, false);
    }

    private function memberLevel(int $folderId, ?Authenticatable $user): int
    {
        if ($user === null) {
            return 0;
        }

        $best = 0;

        foreach ($this->members()[$folderId] ?? [] as $member) {
            $matches = ($member->user_id !== null && (int) $member->user_id === (int) $user->getAuthIdentifier())
                || ($member->role !== null && method_exists($user, 'hasRole') && $user->hasRole($member->role));

            if ($matches) {
                $best = max($best, self::LEVELS[$member->permission] ?? 0);
            }
        }

        return $best;
    }

    /** @return array<int, MediaFolder> */
    private function folders(): array
    {
        return $this->folders ??= MediaFolder::query()
            ->get(['id', 'parent_id', 'visibility', 'password', 'created_by'])
            ->keyBy('id')
            ->all();
    }

    /** @return array<int, list<MediaFolderMember>> */
    private function members(): array
    {
        if ($this->members !== null) {
            return $this->members;
        }

        if (! MediaLibrary::schema()->hasTable(MediaLibrary::tableName('folder_members'))) {
            return $this->members = [];
        }

        return $this->members = MediaFolderMember::query()->get()->groupBy('folder_id')->map(fn ($rows) => $rows->values()->all())->all();
    }
}
