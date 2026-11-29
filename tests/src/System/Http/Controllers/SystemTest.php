<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Http\Controllers;

use Igniter\System\Classes\UpdateManager;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;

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
