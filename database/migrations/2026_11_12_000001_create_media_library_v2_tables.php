<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Tags, polymorphic attachments, versions, the audit log and folder access.
 * Idempotent like the other package migrations; table names come from
 * `media-library.tables`.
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
        $media = MediaLibrary::table();
        $folders = MediaLibrary::tableName('folders');

        foreach ([
            'tenant_id' => fn (Blueprint $t) => $t->string('tenant_id', 64)->nullable()->index(),
            // inherit: the parent's rule; the root counts as public.
            'visibility' => fn (Blueprint $t) => $t->string('visibility', 16)->default('inherit'),
            'password' => fn (Blueprint $t) => $t->string('password')->nullable(),
            'sort_order' => fn (Blueprint $t) => $t->unsignedInteger('sort_order')->default(0),
        ] as $column => $add) {
            if (! Schema::hasColumn($folders, $column)) {
                Schema::table($folders, fn (Blueprint $t) => $add($t));
            }
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('folder_members'))) {
            Schema::create($name, function (Blueprint $t) use ($folders): void {
                $t->id();
                $t->foreignId('folder_id')->constrained($folders)->cascadeOnDelete();
                $t->unsignedBigInteger('user_id')->nullable()->index();
                $t->string('role', 64)->nullable();
                // view < upload < manage
                $t->string('permission', 16)->default('view');
                $t->timestamps();
            });
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('tags'))) {
            Schema::create($name, function (Blueprint $t): void {
                $t->id();
                $t->string('tenant_id', 64)->nullable()->index();
                $t->json('name');
                $t->string('slug', 120)->index();
                $t->string('color', 16)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('taggables'))) {
            Schema::create($name, function (Blueprint $t) use ($media): void {
                $t->foreignId('tag_id')->constrained(MediaLibrary::tableName('tags'))->cascadeOnDelete();
                $t->foreignId('media_id')->constrained($media)->cascadeOnDelete();
                $t->primary(['tag_id', 'media_id']);
            });
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('mediables'))) {
            Schema::create($name, function (Blueprint $t) use ($media): void {
                $t->id();
                // restrict: a file attached to a record is "in use" (MediaUsage).
                $t->foreignId('media_id')->constrained($media)->restrictOnDelete();
                $t->morphs('mediable');
                $t->string('collection', 64)->default('default');
                $t->unsignedInteger('order_column')->default(0);
                $t->json('custom_properties')->nullable();
                $t->timestamps();
                $t->index(['mediable_type', 'mediable_id', 'collection']);
            });
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('versions'))) {
            Schema::create($name, function (Blueprint $t) use ($media): void {
                $t->id();
                $t->foreignId('media_id')->constrained($media)->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->string('disk', 64);
                $t->string('path');
                $t->string('original_filename')->nullable();
                $t->string('mime_type', 127);
                $t->string('extension', 20);
                $t->unsignedBigInteger('size_bytes')->default(0);
                $t->unsignedInteger('width')->nullable();
                $t->unsignedInteger('height')->nullable();
                $t->string('reason', 16);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['media_id', 'version']);
            });
        }

        if (! Schema::hasTable($name = MediaLibrary::tableName('audits'))) {
            Schema::create($name, function (Blueprint $t): void {
                $t->id();
                $t->string('tenant_id', 64)->nullable()->index();
                $t->unsignedBigInteger('media_id')->nullable()->index();
                $t->unsignedBigInteger('folder_id')->nullable()->index();
                $t->string('event', 32)->index();
                $t->unsignedBigInteger('user_id')->nullable()->index();
                $t->json('changes')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['audits', 'versions', 'mediables', 'taggables', 'tags', 'folder_members'] as $key) {
            Schema::dropIfExists(MediaLibrary::tableName($key));
        }
    }
};
