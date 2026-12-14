<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models;

use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/** The row joining a library file to any record (Concerns\HasMediaLibrary). */
class Mediable extends MorphPivot
{
    use Concerns\UsesLibraryConnection;

    public $incrementing = true;

    /** @var array<string, string> */
    protected $casts = ['custom_properties' => 'array', 'order_column' => 'integer'];

    public function getTable(): string
    {
        return $this->table ?? MediaLibrary::tableName('mediables');
    }
}
