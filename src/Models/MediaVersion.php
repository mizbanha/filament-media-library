<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Throwable;

/**
 * A file a media record used to point at, kept when it was replaced or edited
 * so it can be looked at or restored (see Support\Versions).
 *
 * @property int $id
 * @property int $media_id
 * @property int $version
 * @property string $disk
 * @property string $path
 */
class MediaVersion extends Model
{
    use Concerns\UsesLibraryConnection;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'size_bytes' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'version' => 'integer',
    ];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('versions');
    }

    public function url(): ?string
    {
        try {
            return Storage::disk($this->disk)->url($this->path);
        } catch (Throwable) {
            return null;
        }
    }
}
