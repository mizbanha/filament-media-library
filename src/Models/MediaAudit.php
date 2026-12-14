<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * One line of the library's audit log (Support\AuditLog writes them).
 *
 * @property int $id
 * @property string $event
 * @property array<string, mixed>|null $changes
 */
class MediaAudit extends Model
{
    use Concerns\UsesLibraryConnection;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = ['changes' => 'array'];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('audits');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            MediaLibrary::scopeTenant($query);
        });
    }

    /** @return BelongsTo<Model, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::userModel(), 'user_id');
    }
}
