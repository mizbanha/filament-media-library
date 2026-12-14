<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Concerns\HasLibraryTranslations;

/**
 * @property int $id
 * @property string $slug
 * @property string|null $color
 */
class MediaTag extends Model
{
    use Concerns\UsesLibraryConnection;
    use HasLibraryTranslations;

    protected $guarded = [];

    /** @var list<string> */
    public array $translatable = ['name'];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('tags');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            MediaLibrary::scopeTenant($query);
        });

        static::creating(function (MediaTag $tag): void {
            if (MediaLibrary::tenancyEnabled()) {
                $tag->tenant_id ??= MediaLibrary::tenantId();
            }
        });
    }

    /** The tag with this name (any language), created in the current one when new. */
    public static function findOrCreateNamed(string $name): self
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $slug = Str::slug($name) ?: mb_strtolower($name);

        return static::query()->where('slug', $slug)->first()
            ?? static::query()->create(['name' => [app()->getLocale() => $name], 'slug' => $slug]);
    }

    public function label(): string
    {
        return (string) $this->getTranslation('name', app()->getLocale());
    }
}
