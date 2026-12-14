<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * The media table. A fresh install gets the package's full schema. A host that
 * already has its own media table (config `model`) keeps it: only the columns
 * the library's optional features read are added, all nullable, so nothing the
 * host stores is touched. A feature whose column is missing stays off
 * (MediaLibrary::hasColumn), so turning `extend_host_table` off is safe too.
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

        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $t): void {
                $t->id();
                $t->uuid('uuid')->nullable()->unique();
                $t->string('tenant_id', 64)->nullable()->index();
                $t->string('disk', 64);
                $t->string('directory')->nullable();
                $t->string('filename');
                $t->string('original_filename')->nullable();
                $t->string('mime_type', 127)->index();
                $t->string('extension', 20);
                $t->unsignedBigInteger('size_bytes')->default(0);
                $t->unsignedInteger('width')->nullable();
                $t->unsignedInteger('height')->nullable();
                $t->json('title')->nullable();
                $t->json('alt_text')->nullable();
                $t->json('caption')->nullable();
                $t->boolean('is_active')->default(true)->index();
                $t->foreignId('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (! config('media-library.extend_host_table', true)) {
            return;
        }

        $columns = [
            'uuid' => fn (Blueprint $t) => $t->uuid('uuid')->nullable()->index(),
            'tenant_id' => fn (Blueprint $t) => $t->string('tenant_id', 64)->nullable()->index(),
            'checksum' => fn (Blueprint $t) => $t->string('checksum', 64)->nullable()->index(),
            'description' => fn (Blueprint $t) => $t->json('description')->nullable(),
            'focal_x' => fn (Blueprint $t) => $t->decimal('focal_x', 5, 4)->nullable(),
            'focal_y' => fn (Blueprint $t) => $t->decimal('focal_y', 5, 4)->nullable(),
            'duration' => fn (Blueprint $t) => $t->decimal('duration', 10, 2)->nullable(),
            'conversions' => fn (Blueprint $t) => $t->json('conversions')->nullable(),
            'curations' => fn (Blueprint $t) => $t->json('curations')->nullable(),
            'custom_properties' => fn (Blueprint $t) => $t->json('custom_properties')->nullable(),
            'credit' => fn (Blueprint $t) => $t->string('credit')->nullable(),
            'license' => fn (Blueprint $t) => $t->string('license', 64)->nullable(),
            'license_expires_at' => fn (Blueprint $t) => $t->date('license_expires_at')->nullable()->index(),
            'visibility' => fn (Blueprint $t) => $t->string('visibility', 16)->default('public'),
            'version' => fn (Blueprint $t) => $t->unsignedInteger('version')->default(1),
            'deleted_at' => fn (Blueprint $t) => $t->softDeletes(),
        ];

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $add($t));
            }
        }
    }

    public function down(): void
    {
        // Never drops a host's table or the data in it.
    }
};
