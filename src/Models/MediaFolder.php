<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string|null $visibility inherit | public | members | private | password
 * @property string|null $password
 * @property int|null $created_by
 */
class MediaFolder extends Model
{
    use Concerns\UsesLibraryConnection;

    public const VISIBILITIES = ['inherit', 'public', 'members', 'private', 'password'];

    protected $fillable = ['parent_id', 'name', 'created_by', 'visibility', 'password', 'tenant_id', 'sort_order', 'auto_key'];

    protected $hidden = ['password'];

    /** @var array<string, string> */
    protected $casts = [
        'parent_id' => 'integer',
        'created_by' => 'integer',
    ];

    private static ?bool $hasTenantColumn = null;

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('folders');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            if (self::tenantColumn()) {
                MediaLibrary::scopeTenant($query);
            }
        });

        static::creating(function (MediaFolder $folder): void {
            if (MediaLibrary::tenancyEnabled() && self::tenantColumn()) {
                $folder->tenant_id ??= MediaLibrary::tenantId();
            }
        });
    }

    private static function tenantColumn(): bool
    {
        return self::$hasTenantColumn ??= MediaLibrary::schema()->hasColumn(MediaLibrary::tableName('folders'), 'tenant_id');
    }

    /** @return BelongsTo<MediaFolder, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<MediaFolder, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<Model, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(MediaLibrary::model(), 'folder_id');
    }

    /** @return HasMany<MediaFolderMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(MediaFolderMember::class, 'folder_id');
    }

    /**
     * Root first, this folder last — for the breadcrumb.
     *
     * @return list<MediaFolder>
     */
    public function ancestry(): array
    {
        $chain = [];
        $folder = $this;
        $guard = 0;

        // The guard stops a corrupted parent loop from hanging the request.
        while ($folder !== null && $guard++ < 50) {
            array_unshift($chain, $folder);
            $folder = $folder->parent;
        }

        return $chain;
    }

    /** Whether $candidate is this folder or one of its descendants. */
    public function containsOrIs(int $candidateId): bool
    {
        $folder = MediaFolder::query()->find($candidateId);
        $guard = 0;

        while ($folder !== null && $guard++ < 50) {
            if ((int) $folder->getKey() === (int) $this->getKey()) {
                return true;
            }

            $folder = $folder->parent;
        }

        return false;
    }

    public static function resetSchemaCache(): void
    {
        self::$hasTenantColumn = null;
    }
}
