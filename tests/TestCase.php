<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\LivewireServiceProvider;
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\MediaLibraryServiceProvider;
use Mizbanha\FilamentMediaLibrary\Support\MediaUsage;
use Mizbanha\FilamentMediaLibrary\Support\Sources;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * The package on its own, in native mode: SQLite in memory, a fake public
 * disk, a user who may do everything (a test narrows that with Gate::before).
 */
abstract class TestCase extends Orchestra
{
    protected TestUser $user;

    protected function getPackageProviders($app): array
    {
        return array_values(array_filter([
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            MediaLibraryServiceProvider::class,
        ], 'class_exists'));
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', TestUser::class);
        $app['config']->set('media-library.conversions_queue', 'sync');
        $app['config']->set('media-library.security.uploads_per_minute', 0);
        $app['config']->set('filesystems.disks.public', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/public'), 'url' => '/storage', 'visibility' => 'public']);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Sources::reset();
        Storage::fake('public');
        Storage::fake('local');
        MediaLibrary::flushSchemaCache();
        MediaUsage::flush();

        // The host's policy, reduced to "yes" — tests that need a "no" say so.
        Gate::before(fn ($user, string $ability) => $ability === 'media-library.bypass-folder-access' ? null : true);

        $this->user = TestUser::query()->create(['name' => 'Editor', 'email' => 'editor@example.test']);
        $this->actingAs($this->user);
    }
}

class TestUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

class TestPost extends Model
{
    use HasMediaLibrary;

    protected $table = 'test_posts';

    protected $guarded = [];

    public function registerMediaCollections(): void
    {
        $this->mediaCollection('cover')->single()->accepts('image/*');
        $this->mediaCollection('gallery')->accepts('image/*')->max(3);
    }
}
