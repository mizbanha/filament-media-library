<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Concerns\HasLibraryTranslations;

/**
 * The package's own media model, used when the host has none (the default).
 * Extend it, or point `media-library.model` at any model with the same columns.
 *
 * @property int $id
 * @property string $disk
 * @property string|null $directory
 * @property string $filename
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 */
class Media extends Model
{
    use Concerns\UsesLibraryConnection;
    use HasLibraryTranslations;
    use SoftDeletes;

    protected $guarded = [];

    /** @var list<string> */
    public array $translatable = ['title', 'alt_text', 'caption', 'description', 'transcript'];

    /** @var array<string, string> */
    protected $casts = [
        'size_bytes' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'is_active' => 'boolean',
        'focal_x' => 'float',
        'focal_y' => 'float',
        'duration' => 'float',
        'version' => 'integer',
        'conversions' => 'array',
        'curations' => 'array',
        'custom_properties' => 'array',
        'license_expires_at' => 'date',
    ];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('media');
    }

    protected static function booted(): void
    {
        static::creating(function (Media $media): void {
            $media->uuid ??= (string) Str::uuid();
        });
    }

    /** @return BelongsTo<Model, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::userModel(), 'created_by');
    }

    /** @return BelongsTo<MediaFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /** @return BelongsToMany<MediaTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(MediaTag::class, MediaLibrary::tableName('taggables'), 'media_id', 'tag_id');
    }

    /** @return HasMany<MediaVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MediaVersion::class, 'media_id')->orderByDesc('version');
    }

    /** The file's URL, or one of its conversions' ('thumb', 'large', …). */
    public function getUrl(?string $conversion = null): ?string
    {
        return $conversion === null ? MediaLibrary::url($this) : MediaLibrary::conversionUrl($this, $conversion);
    }
}
