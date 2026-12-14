<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Models\Media;

/**
 * Transcripts of video and audio (translatable, like the description). Nullable
 * and additive; skipped when `extend_host_table` is off, which turns the field off.
 */
return new class extends Migration
{
    /** On `media-library.connection` when the library has its own database. */
    public function getConnection(): ?string
    {
        return MediaLibrary::connection();
    }

    public function up(): void
    {
        $table = MediaLibrary::table();

        if (! Schema::hasTable($table) || Schema::hasColumn($table, 'transcript')) {
            return;
        }

        $native = is_a(MediaLibrary::model(), Media::class, true);

        if ($native || config('media-library.extend_host_table', true)) {
            Schema::table($table, fn (Blueprint $t) => $t->longText('transcript')->nullable());
        }

        MediaLibrary::flushSchemaCache();
    }

    public function down(): void
    {
        // Never drops a host's data.
    }
};
