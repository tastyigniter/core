<?php

declare(strict_types=1);

namespace Igniter\Tests\Main\Providers;

use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Main\Providers\AssetsServiceProvider;
use Igniter\System\Facades\Assets;
use Illuminate\Foundation\Application;

it('registers assets when not running in console and not in admin', function() {
    $app = mock(Application::class)->makePartial();
    $app->shouldReceive('runningInConsole')->andReturn(false);
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturn(false);
    $app->shouldReceive('resolving')->withArgs(function($name, $callback): true {
        $callback(app('assets'));

        return true;
    });

    $provider = new AssetsServiceProvider($app);
    $provider->register();

    expect(Assets::getJs())->toBeNull()
        ->and(Assets::getCss())->toBeNull();
});

it('does not add theme assets when resolved while running in console', function() {
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturn(false);
    $app = mock(Application::class)->makePartial();
    $app->shouldReceive('runningInConsole')->andReturn(true)->once();
    $app->shouldReceive('resolving')->withArgs(function($name, $callback): true {
        $manager = mock(\Igniter\System\Libraries\Assets::class);
        $manager->shouldNotReceive('registerSourcePath');
        $callback($manager);

        return true;
    });

    $provider = new AssetsServiceProvider($app);
    $provider->register();
});

it('does not add theme assets when resolved during an admin request', function() {
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturn(true);
    $app = mock(Application::class)->makePartial();
    $app->shouldReceive('runningInConsole')->andReturn(false);
    $app->shouldReceive('resolving')->withArgs(function($name, $callback): true {
        $manager = mock(\Igniter\System\Libraries\Assets::class);
        $manager->shouldNotReceive('registerSourcePath');
        $callback($manager);

        return true;
    });

    $provider = new AssetsServiceProvider($app);
    $provider->register();
});
