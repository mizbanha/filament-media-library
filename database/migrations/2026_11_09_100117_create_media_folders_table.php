<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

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

        // Kept idempotent: a host may already have run an earlier copy.
        if (! Schema::hasTable($folders)) {
            Schema::create($folders, function (Blueprint $table) use ($folders) {
                $table->id();
                // A folder can only be removed once it is empty (see MediaLibrary),
                // so a parent is never deleted out from under its children.
                $table->foreignId('parent_id')->nullable()->constrained($folders)->restrictOnDelete();
                $table->string('name', 120);
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();

                $table->index(['parent_id', 'name']);
            });
        }

        if (! Schema::hasColumn(MediaLibrary::table(), 'folder_id')) {
            Schema::table(MediaLibrary::table(), function (Blueprint $table) use ($folders) {
                $table->foreignId('folder_id')->nullable()->after('id')->constrained($folders)->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(MediaLibrary::table(), 'folder_id')) {
            Schema::table(MediaLibrary::table(), function (Blueprint $table) {
                $table->dropConstrainedForeignId('folder_id');
            });
        }

        Schema::dropIfExists(MediaLibrary::tableName('folders'));
    }
};
