<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Model;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Who may do what in a folder whose visibility is `members`: one user, or every
 * user holding a role; permission view < upload < manage (Support\FolderAccess).
 *
 * @property int $folder_id
 * @property int|null $user_id
 * @property string|null $role
 * @property string $permission
 */
class MediaFolderMember extends Model
{
    use Concerns\UsesLibraryConnection;

    protected $guarded = [];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('folder_members');
    }
}
