<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Http\Controllers;

use Exception;
use Igniter\System\Classes\PackageInfo;
use Igniter\System\Classes\UpdateManager;

it('loads updates index page', function() {
    actingAsSuperUser()
        ->get(route('igniter.system.updates'))
        ->assertOk();
});

it('flashes error when requesting update list fails', function() {
    $updateManager = mock(UpdateManager::class);
    app()->instance(UpdateManager::class, $updateManager);
    $updateManager->shouldReceive('requestUpdateList')->andThrow(new Exception('Error requesting update list'));
    $updateManager->shouldReceive('hasPendingMigrations')->andReturnFalse();

    actingAsSuperUser()
        ->post(route('igniter.system.updates'))
        ->assertOk();
});

it('syncs carte licence when loading updates index page with a valid carte', function() {
    $updateManager = mock(UpdateManager::class);
    app()->instance(UpdateManager::class, $updateManager);
    $updateManager->shouldReceive('hasValidCarte')->andReturnTrue();
    $updateManager->shouldReceive('syncCarteLicence')->once();
    $updateManager->shouldReceive('getCarteInfo')->andReturnNull();
    $updateManager->shouldReceive('hasLicenceWarning')->andReturnFalse();
    $updateManager->shouldReceive('requestUpdateList')->andThrow(new Exception('Error requesting update list'));
    $updateManager->shouldReceive('hasPendingMigrations')->andReturnFalse();

    actingAsSuperUser()
        ->get(route('igniter.system.updates'))
        ->assertOk();
});

function mockUpdateListWith(array $items): void
{
    $updateManager = mock(UpdateManager::class)->makePartial();
    app()->instance(UpdateManager::class, $updateManager);
    $updateManager->shouldReceive('hasValidCarte')->andReturnFalse();
    $updateManager->shouldReceive('getCarteInfo')->andReturn(['name' => 'Test Site', 'owner' => 'Test Owner', 'url' => 'https://example.com', 'description' => '', 'items_count' => 0]);
    $updateManager->shouldReceive('hasLicenceWarning')->andReturnFalse();
    $updateManager->shouldReceive('hasPendingMigrations')->andReturnFalse();
    $updateManager->shouldReceive('getInstalledItems')->andReturn([]);
    $updateManager->shouldReceive('requestUpdateList')->andReturn([
        'count' => count($items),
        'items' => collect($items),
        'ignoredItems' => collect(),
        'last_checked_at' => now()->toDateTimeString(),
    ]);
}

it('renders release notes with a show more toggle on the updates list', function() {
    mockUpdateListWith([
        new PackageInfo('igniter.cart', 'igniter/cart', 'extension', 'Cart', '1.1.0', installedVersion: '1.0.0', tags: [
            'data' => [['tag' => 'v1.1.0', 'description' => '- Fixed a bug']],
        ]),
    ]);

    actingAsSuperUser()
        ->get(route('igniter.system.updates'))
        ->assertOk()
        ->assertSee('data-release-notes', false)
        ->assertSee('<li>Fixed a bug</li>', false)
        ->assertSee('data-label-less="Show less"', false)
        ->assertSee('Show more');
});

it('renders release notes unavailable on the updates list when fetching them failed', function() {
    mockUpdateListWith([
        new PackageInfo('igniter.cart', 'igniter/cart', 'extension', 'Cart', '1.1.0', installedVersion: '1.0.0', changeLogUnavailable: true),
    ]);

    actingAsSuperUser()
        ->get(route('igniter.system.updates'))
        ->assertOk()
        ->assertSee('Release notes unavailable')
        ->assertDontSee('data-release-notes', false);
});
