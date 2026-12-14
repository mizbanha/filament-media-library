<?php

use App\Models\Media;
use App\Models\Setting;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager;
use Mizbanha\FilamentMediaLibrary\Models\MediaFolder;
use Mizbanha\FilamentMediaLibrary\Support\BasicStorer;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The media library's server side: folders, moving, uploading and — the part
 * that protects content — refusing to delete a file something still uses.
 *
 * Hand-built schema (the repository's migrations cannot run on SQLite); one real
 * foreign key to media stands in for the ~30 the application has.
 */
uses(TestCase::class);

beforeEach(function () {
    activity()->disableLogging();

    // The host wiring the package is tested against (a real application's).
    config([
        'media-library.model' => Media::class,
        'media-library.storer' => BasicStorer::class,
        'media-library.usage.settings' => ['model' => Setting::class],
    ]);

    Cache::flush();
    MediaUsage::flush();

    Schema::create('migrations', function (Blueprint $table) {
        $table->id();
        $table->string('migration');
        $table->integer('batch');
    });
    DB::table('migrations')->insert(['migration' => 'test', 'batch' => 1]);

    Schema::create('settings', function (Blueprint $table) {
        $table->id();
        $table->string('key');
        $table->string('group');
        $table->json('value')->nullable();
        $table->timestamps();
    });

    Schema::create('media_folders', function (Blueprint $table) {
        $table->id();
        $table->foreignId('parent_id')->nullable()->constrained('media_folders');
        $table->string('name');
        $table->unsignedBigInteger('created_by')->nullable();
        $table->timestamps();
    });

    Schema::create('media', function (Blueprint $table) {
        $table->id();
        $table->foreignId('folder_id')->nullable()->constrained('media_folders')->nullOnDelete();
        $table->string('disk');
        $table->string('directory')->nullable();
        $table->string('filename');
        $table->string('original_filename')->nullable();
        $table->string('mime_type')->nullable();
        $table->string('extension')->nullable();
        $table->unsignedBigInteger('size_bytes')->nullable();
        $table->unsignedInteger('width')->nullable();
        $table->unsignedInteger('height')->nullable();
        $table->json('title')->nullable();
        $table->json('alt_text')->nullable();
        $table->json('caption')->nullable();
        $table->boolean('is_active')->default(true);
        $table->unsignedBigInteger('created_by')->nullable();
        $table->timestamps();
    });

    Schema::create('banners', function (Blueprint $table) {
        $table->id();
        // cascadeOnDelete on purpose: the dangerous case the library must stop.
        $table->foreignId('image_id')->constrained('media')->cascadeOnDelete();
    });

    Storage::fake('public');
    config(['uploads.user.media_disk' => 'public', 'media.directory' => 'media', 'media-library.disk' => 'public']);

    // The real gate: an editor holding exactly the media permissions.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->nullable();
        $table->string('password')->nullable();
        $table->string('status')->default('active');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('permissions', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('guard_name');
        $table->timestamps();
    });
    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('guard_name');
        $table->timestamps();
    });
    Schema::create('model_has_permissions', function (Blueprint $table) {
        $table->unsignedBigInteger('permission_id');
        $table->string('model_type');
        $table->unsignedBigInteger('model_id');
    });
    Schema::create('model_has_roles', function (Blueprint $table) {
        $table->unsignedBigInteger('role_id');
        $table->string('model_type');
        $table->unsignedBigInteger('model_id');
    });
    Schema::create('role_has_permissions', function (Blueprint $table) {
        $table->unsignedBigInteger('permission_id');
        $table->unsignedBigInteger('role_id');
    });
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $editor = User::query()->create(['name' => 'Editor', 'email' => 'editor@t.test', 'password' => 'x']);

    foreach (['view_any', 'view', 'create', 'update', 'delete'] as $ability) {
        Permission::query()->create(['name' => "media.{$ability}", 'guard_name' => 'web']);
    }

    $editor->givePermissionTo(Permission::query()->pluck('name')->all());
    $this->actingAs($editor);
});

afterEach(function () {
    foreach ([
        'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions', 'users',
        'banners', 'media', 'media_folders', 'settings', 'migrations',
    ] as $table) {
        Schema::dropIfExists($table);
    }

    activity()->enableLogging();
});

function libraryFile(array $attributes = []): Media
{
    $filename = ($attributes['filename'] ?? uniqid('f')).'.webp';
    Storage::disk('public')->put("media/{$filename}", 'x');

    // forceCreate: folder_id is the package column, not in the host $fillable.
    return Media::query()->forceCreate([
        'disk' => 'public',
        'directory' => 'media',
        'filename' => $filename,
        'original_filename' => $attributes['original_filename'] ?? 'photo.png',
        'mime_type' => 'image/webp',
        'extension' => 'webp',
        'size_bytes' => 1,
        'width' => 10,
        'height' => 10,
        'is_active' => true,
        'folder_id' => $attributes['folder_id'] ?? null,
    ]);
}

it('refuses to delete a file that is still used, and keeps the row that uses it', function () {
    $media = libraryFile();
    DB::table('banners')->insert(['image_id' => $media->id]);

    Livewire::test(MediaManager::class, ['inline' => true])
        ->call('deleteMedia', $media->id)
        ->assertDispatched('cf-media-toast', type: 'error');

    expect(Media::query()->find($media->id))->not->toBeNull()
        ->and(DB::table('banners')->count())->toBe(1);
});

it('refuses to delete a file referenced from settings', function () {
    $media = libraryFile();
    DB::table('settings')->insert(['group' => 'branding', 'key' => 'logo', 'value' => json_encode((string) $media->id)]);

    expect(MediaUsage::isUsed($media))->toBeTrue();

    Livewire::test(MediaManager::class, ['inline' => true])->call('deleteMedia', $media->id);

    expect(Media::query()->find($media->id))->not->toBeNull();
});

it('deletes an unused file together with its stored file', function () {
    $media = libraryFile(['filename' => 'gone']);

    Livewire::test(MediaManager::class, ['inline' => true])->call('deleteMedia', $media->id);

    expect(Media::query()->find($media->id))->toBeNull()
        ->and(Storage::disk('public')->exists('media/gone.webp'))->toBeFalse();
});

it('skips used files in a bulk delete and removes the rest', function () {
    $used = libraryFile();
    $free = libraryFile();
    DB::table('banners')->insert(['image_id' => $used->id]);

    Livewire::test(MediaManager::class, ['inline' => true])
        ->set('selected', [$used->id, $free->id])
        ->call('deleteSelected');

    expect(Media::query()->pluck('id')->all())->toBe([$used->id]);
});

it('creates, renames and refuses to delete a non-empty folder', function () {
    $component = Livewire::test(MediaManager::class, ['inline' => true])->call('createFolder', 'Products');
    $folder = MediaFolder::query()->firstOrFail();

    $component->call('createFolder', 'Products')->assertDispatched('cf-media-toast', type: 'error');
    expect(MediaFolder::query()->count())->toBe(1);

    $component->call('renameFolder', $folder->id, 'Shop');
    expect($folder->fresh()->name)->toBe('Shop');

    libraryFile(['folder_id' => $folder->id]);
    $component->call('deleteFolder', $folder->id);
    expect(MediaFolder::query()->count())->toBe(1);
});

it('moves files between folders and never moves a folder into itself', function () {
    $parent = MediaFolder::query()->create(['name' => 'A']);
    $child = MediaFolder::query()->create(['name' => 'B', 'parent_id' => $parent->id]);
    $media = libraryFile();

    $component = Livewire::test(MediaManager::class, ['inline' => true])
        ->call('moveTo', $child->id, [$media->id]);
    expect($media->fresh()->folder_id)->toBe($child->id);

    $component->call('moveFolder', $parent->id, $child->id)->assertDispatched('cf-media-toast', type: 'error');
    expect($parent->fresh()->parent_id)->toBeNull();
});

it('stores an upload into the open folder and selects it in the picker', function () {
    $folder = MediaFolder::query()->create(['name' => 'Uploads']);

    $component = Livewire::test(MediaManager::class)
        ->call('openPicker', 'field-1', false, [])
        ->call('openFolder', $folder->id)
        ->set('upload', UploadedFile::fake()->image('sunrise.png', 64, 48))
        ->call('storeUpload');

    $media = Media::query()->firstOrFail();

    expect($media->folder_id)->toBe($folder->id)
        ->and($media->original_filename)->toBe('sunrise.png')
        ->and($component->get('selected'))->toBe([$media->id]);
});

it('rejects an upload that is not an accepted image', function () {
    Livewire::test(MediaManager::class)
        ->call('openPicker', 'field-1', false, [])
        ->set('upload', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->call('storeUpload');

    expect(Media::query()->count())->toBe(0);
});

it('answers the field that asked with the chosen files in order', function () {
    $first = libraryFile();
    $second = libraryFile();

    Livewire::test(MediaManager::class)
        ->call('openPicker', 'gallery', true, [])
        ->call('toggle', $second->id)
        ->call('toggle', $first->id)
        ->call('confirm')
        ->assertDispatched('cf-media-picked', fn (string $name, array $params): bool => $params['target'] === 'gallery'
            && $params['ids'] === [$second->id, $first->id])
        ->assertSet('open', false);
});

/*
| "Add from library" on a relation manager: stand-ins for a product and its
| images, so the attach path is tested without the host's product schema.
*/
class MlTestOwner extends Model
{
    protected $table = 'ml_owners';

    protected $guarded = [];

    public $timestamps = false;

    public function images(): HasMany
    {
        return $this->hasMany(MlTestImage::class, 'owner_id');
    }
}

class MlTestImage extends Model
{
    protected $table = 'ml_owner_images';

    protected $guarded = [];

    public $timestamps = false;
}

class MlTestImagesManager extends RelationManager
{
    protected static string $relationship = 'images';
}

it('attaches chosen files to a configured relation manager, primary first, without duplicates', function () {
    Schema::create('ml_owners', fn (Blueprint $t) => $t->id());
    Schema::create('ml_owner_images', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('owner_id');
        $t->unsignedBigInteger('media_id');
        $t->unsignedInteger('sort_order')->default(0);
        $t->boolean('is_primary')->default(false);
    });
    config(['media-library.attach' => [MlTestImagesManager::class => ['foreign_key' => 'media_id', 'primary_column' => 'is_primary']]]);
    Gate::define('update', fn () => true);

    $owner = MlTestOwner::query()->create();
    $a = libraryFile();
    $b = libraryFile();
    $owner->images()->create(['media_id' => $a->id, 'sort_order' => 0, 'is_primary' => false]);

    Livewire::test(MediaManager::class)
        ->call('openPicker', 'attach:'.encrypt([MlTestImagesManager::class, MlTestOwner::class, $owner->id]), true, [])
        ->call('toggle', $a->id)
        ->call('toggle', $b->id)
        ->call('confirm')
        ->assertDispatched('cf-media-attached');

    $rows = $owner->images()->orderBy('sort_order')->get(['media_id', 'sort_order', 'is_primary'])->toArray();

    expect($rows)->toHaveCount(2)
        ->and($rows[1]['media_id'])->toBe($b->id)
        ->and((bool) $rows[1]['is_primary'])->toBeTrue();

    Schema::dropIfExists('ml_owner_images');
    Schema::dropIfExists('ml_owners');
});

it('refuses an attach target that was not issued by the server', function () {
    Livewire::test(MediaManager::class)
        ->call('openPicker', 'attach:'.base64_encode('{"forged":true}'), true, [])
        ->call('confirm')
        ->assertForbidden();
});
