<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Http\Controllers;

use Facades\Igniter\System\Helpers\CacheHelper;
use Igniter\System\Classes\UpdateManager;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;

function fakePendingMigrations(bool $pending): void
{
    $updateManager = mock(UpdateManager::class)->makePartial();
    $updateManager->shouldReceive('hasPendingMigrations')->andReturn($pending);
    app()->instance(UpdateManager::class, $updateManager);
}

it('shows the pending migrations warning on admin pages', function() {
    fakePendingMigrations(true);

    actingAsSuperUser()
        ->get(route('igniter.system.extensions'))
        ->assertOk()
        ->assertSee('id="pending-migrations-alert"', false)
        ->assertSee(lang('igniter::system.system.button_view_system'))
        ->assertSee(admin_url('system'), false);
});

it('hides the pending migrations warning on the system page', function() {
    Http::fake(['*' => Http::response('', 404)]);
    fakePendingMigrations(true);

    actingAsSuperUser()
        ->get(route('igniter.system.system'))
        ->assertOk()
        ->assertDontSee('id="pending-migrations-alert"', false);
});

it('hides the pending migrations warning when there are no pending migrations', function() {
    fakePendingMigrations(false);

    actingAsSuperUser()
        ->get(route('igniter.system.extensions'))
        ->assertOk()
        ->assertDontSee('id="pending-migrations-alert"', false);
});

it('hides the pending migrations warning from users who cannot manage the system', function() {
    fakePendingMigrations(true);

    $role = UserRole::factory()->create(['permissions' => ['Admin.Extensions' => 1]]);
    $user = User::factory()->create(['user_role_id' => $role->getKey()]);

    $this->actingAs($user, 'igniter-admin')
        ->get(route('igniter.system.extensions'))
        ->assertOk()
        ->assertDontSee('id="pending-migrations-alert"', false);
});

it('clears cache from the system page', function() {
    Http::fake(['*' => Http::response('', 404)]);
    CacheHelper::shouldReceive('clear')->once();

    actingAsSuperUser()
        ->post(route('igniter.system.system'), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onClearCache',
        ])
        ->assertOk()
        ->assertJsonStructure(['#system-page-content']);
});

it('migrates the database from the system page', function() {
    Http::fake(['*' => Http::response('', 404)]);
    $kernel = mock(Kernel::class);
    $kernel->shouldReceive('call')->with('migrate', ['--force' => true])->once()->andReturn(0);
    Artisan::swap($kernel);
    $updateManager = mock(UpdateManager::class)->makePartial();
    $updateManager->shouldReceive('migrate')->once();
    $updateManager->shouldReceive('hasPendingMigrations')->andReturnFalse();
    app()->instance(UpdateManager::class, $updateManager);

    actingAsSuperUser()
        ->post(route('igniter.system.system'), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMigrateDatabase',
        ])
        ->assertOk()
        ->assertJsonStructure(['#system-page-content']);
});

it('flashes error when database migration fails', function() {
    $kernel = mock(Kernel::class);
    $kernel->shouldReceive('call')->andThrow(new RuntimeException('Migration failed'));
    Artisan::swap($kernel);

    actingAsSuperUser()
        ->post(route('igniter.system.system'), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMigrateDatabase',
        ])
        ->assertSee('Migration failed');
});
