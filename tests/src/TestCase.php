<?php

declare(strict_types=1);

namespace Igniter\Tests;

use Carbon\Carbon;
use Closure;
use Igniter\Flame\Database\Model;
use Igniter\Flame\ServiceProvider;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Events\ThemeGetActiveEvent;
use Igniter\System\Classes\ComponentManager;
use Igniter\System\Classes\PackageManifest;
use Igniter\Tests\System\Fixtures\TestBladeComponent;
use Igniter\Tests\System\Fixtures\TestComponent;
use Igniter\Tests\System\Fixtures\TestComponentWithLifecycle;
use Igniter\Tests\System\Fixtures\TestLivewireComponent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\View;
use Livewire\LivewireServiceProvider;
use Override;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    use DatabaseTransactions;

    #[Override]
    protected function setUp(): void
    {
        // Each test boots a new application with its own event dispatcher, and Laravel clears
        // its booted models for it. Forget which models had their before/after hooks registered
        // too, so they register again on the new dispatcher instead of being left without them.
        Closure::bind(fn() => static::$eventsBooted = [], null, Model::class)();

        parent::setUp();

        Carbon::setLocale($this->app->getLocale());
    }

    #[Override]
    protected function getPackageProviders($app)
    {
        return [
            LivewireServiceProvider::class,
            ServiceProvider::class,
        ];
    }

    #[Override]
    protected function defineEnvironment($app)
    {
        $viewPaths = $app['config']->get('view.paths');
        $viewPaths[] = __DIR__.'/../resources/views/';

        $app['config']->set('view.paths', $viewPaths);

        Igniter::loadControllersFrom(__DIR__.'/Fixtures/Controllers', 'Igniter\\Tests\\Fixtures\\Controllers');
        Igniter::loadResourcesFrom(__DIR__.'/../resources', 'igniter.tests');
        View::addNamespace('tests.admin', __DIR__.'/../resources/views');

        $app['config']->set('igniter-system.defaultTheme', 'tests-theme');
        // The shared testbench database can hold another package's default theme row (the
        // storefront tests commit storefront-fixture), which would win over the config above.
        $app['events']->listen(ThemeGetActiveEvent::eventName(), fn(): string => 'tests-theme');
        $app->afterResolving(ThemeManager::class, function(ThemeManager $themeManager) {
            $themeManager->addDirectory(__DIR__.'/../resources/themes');
        });

        resolve(ComponentManager::class)->registerCallback(function(ComponentManager $manager) {
            $manager->registerComponent(TestComponent::class, TestComponent::componentMeta());
            $manager->registerComponent(TestComponentWithLifecycle::class, TestComponentWithLifecycle::componentMeta());
            $manager->registerComponent(TestLivewireComponent::class, TestLivewireComponent::componentMeta());
            $manager->registerComponent(TestBladeComponent::class, TestBladeComponent::componentMeta());
        });
    }

    #[Override]
    protected function defineDatabaseMigrations()
    {
        if (!RefreshDatabaseState::$migrated) {
            if (!Igniter::hasDatabase()) {
                $this->artisan('igniter:up');
            }

            $this->refreshApplication();

            $this->setUpParallelTestingCallbacks();

            RefreshDatabaseState::$migrated = true;
        }
    }

    #[Override]
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app->afterResolving(PackageManifest::class, function($instance) {
            $instance->vendorPath = __DIR__.'/../../vendor';
        });

        $configs = ['currency', 'geocoder', 'system'];

        foreach ($configs as $config) {
            $app['config']->set('igniter.'.$config, require(__DIR__.sprintf('/../../config/%s.php', $config)));
        }
    }
}
