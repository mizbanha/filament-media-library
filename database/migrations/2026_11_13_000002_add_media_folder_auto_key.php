<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Folders the library makes on its own for a model, a record or a collection
 * (`auto_folders`) carry what they belong to, e.g. "App\Models\Post:12:gallery",
 * so they are found again after a rename. Null on every folder a person made.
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
        $folders = MediaLibrary::tableName('folders');

        if (Schema::hasTable($folders) && ! Schema::hasColumn($folders, 'auto_key')) {
            Schema::table($folders, fn (Blueprint $t) => $t->string('auto_key', 191)->nullable()->index());
        }
    }

    public function down(): void
    {
        $folders = MediaLibrary::tableName('folders');

        if (Schema::hasTable($folders) && Schema::hasColumn($folders, 'auto_key')) {
            Schema::table($folders, function (Blueprint $t): void {
                $t->dropIndex(['auto_key']);
                $t->dropColumn('auto_key');
            });
        }
    }
};
