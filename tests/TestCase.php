<?php

namespace Iquesters\Report\Tests;

use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\ServiceProvider as BreadcrumbsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Iquesters\Foundation\FoundationServiceProvider;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\Foundation\Support\Uid;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\OrganisationServiceProvider;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Report\ReportServiceProvider;
use Iquesters\Report\Tests\Fixtures\SalesReport;
use Iquesters\Report\Tests\Fixtures\User;
use Iquesters\UserInterface\UserInterfaceServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionServiceProvider;

use function Orchestra\Testbench\load_migration_paths;

#[WithMigration]
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Settings are cached before the test's transaction starts: start clean.
        Cache::flush();
        ConfProvider::forget();
    }

    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
            SanctumServiceProvider::class,
            BreadcrumbsServiceProvider::class,
            FoundationServiceProvider::class,
            UserInterfaceServiceProvider::class,
            OrganisationServiceProvider::class,
            ReportServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return ['Breadcrumbs' => Breadcrumbs::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('permission.cache.store', 'array');
        // A report as a module offers it.
        $app->tag([SalesReport::class], Report::TAG);
    }

    /** Only says where they are: the tables are built once a run, and each test's changes are undone (loadMigrationsFrom() rebuilt them for every test). */
    protected function defineDatabaseMigrations(): void
    {
        load_migration_paths($this->app, __DIR__.'/database/migrations');
    }

    protected function makeUser(?string $role = null): User
    {
        $user = User::create([
            'name' => 'Test '.Str::random(6),
            'status' => 'active',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => bcrypt(Str::random(20)),
        ]);

        if ($role) {
            Role::findOrCreate($role, 'web');
            $user->assignRole($role);
        }

        return $user;
    }

    protected function makeOrganisation(string $name = 'Book Club'): Organisation
    {
        return Organisation::create([
            'uid' => Uid::make(),
            'name' => $name,
            'description' => "{$name} organisation",
            'status' => 'active',
        ]);
    }

    /** A user who belongs to the organisation ("admin": its org-admin). */
    protected function memberOf(Organisation $organisation, string $role = 'user'): User
    {
        $user = $this->makeUser($role);
        OrganisationRoles::join($user, $organisation, $role === 'admin' ? 'org-admin' : 'member');

        return $user;
    }
}
