<?php

declare(strict_types=1);

namespace Igniter\Admin;

use Igniter\Admin\Classes\Navigation;
use Igniter\Admin\Classes\OnboardingSteps;
use Igniter\Admin\Classes\RouteRegistrar;
use Igniter\Admin\Classes\Template;
use Igniter\Admin\Classes\Widgets;
use Igniter\Admin\DashboardWidgets\Charts;
use Igniter\Admin\DashboardWidgets\Statistics;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Helpers\AdminHelper;
use Igniter\Admin\Models\Status;
use Igniter\Admin\Models\StatusHistory;
use Igniter\Admin\Providers\EventServiceProvider;
use Igniter\Admin\Providers\FormServiceProvider;
use Igniter\Admin\Providers\MenuItemServiceProvider;
use Igniter\Admin\Providers\PermissionServiceProvider;
use Igniter\Flame\Providers\AppServiceProvider;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\System\Libraries\Assets;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\Facades\Route;
use Override;

class ServiceProvider extends AppServiceProvider
{
    /**
     * Bootstrap the service provider.
     */
    public function boot(): void
    {
        $this->loadViewsFrom($this->root.'/resources/views/admin', 'igniter.admin');
        $this->loadAnonymousComponentFrom('igniter.admin::_components.', 'igniter.admin');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                $this->root.'/public' => public_path('vendor/igniter'),
            ], ['igniter-assets', 'laravel-assets']);
        }

        $this->defineRoutes();
        $this->defineEloquentMorphMaps();
    }

    /**
     * Register the service provider.
     */
    #[Override]
    public function register(): void
    {
        $this->clearStaticRegistries();
        $this->registerSingletons();
        $this->registerFacadeAliases();

        Igniter::loadControllersFrom(igniter_path('src/Admin/Http/Controllers'), 'Igniter\\Admin\\Http\\Controllers');

        $this->app->register(EventServiceProvider::class);
        $this->app->register(FormServiceProvider::class);
        $this->app->register(MenuItemServiceProvider::class);
        $this->app->register(PermissionServiceProvider::class);

        $this->registerAssets();
    }

    /**
     * Register singletons
     */
    protected function registerSingletons()
    {
        $this->app->singleton(AdminHelper::class);

        // Scoped: page state (title, buttons, blocks, active menu item, back URL, built
        // menu items) belongs to one request. Registrations made while booting are kept
        // in static registries on these classes, see clearStaticRegistries().
        $this->app->scoped('admin.menu', fn($app): Navigation => new Navigation);

        $this->app->scoped('admin.template', fn($app): Template => new Template);

        $this->app->singleton(OnboardingSteps::class);
        $this->app->singleton(Widgets::class);
    }

    protected function registerFacadeAliases()
    {
        $loader = AliasLoader::getInstance();

        foreach ([
            'AdminMenu' => AdminMenu::class,
            'Template' => Facades\Template::class,
        ] as $alias => $class) {
            $loader->alias($alias, $class);
        }
    }

    protected function registerAssets()
    {
        // Decided when assets are resolved, once per request, not when the
        // application boots: long-running workers boot without a real request.
        $this->app->resolving('assets', function(Assets $manager) {
            if (!Igniter::runningInAdmin()) {
                return;
            }

            $manager->registerSourcePath(public_path('vendor/igniter'));
            $manager->registerSourcePath(File::symbolizePath('igniter::/'));

            $manager->addFromManifest($this->root.'/resources/views/admin/_meta/assets.json');
        });
    }

    protected function defineEloquentMorphMaps()
    {
        Relation::morphMap([
            'status_history' => StatusHistory::class,
            'statuses' => Status::class,
        ]);
    }

    protected function defineRoutes()
    {
        if (!app()->routesAreCached()) {
            Route::group([], function($router) {
                (new RouteRegistrar($router))->all();
            });
        }
    }

    /**
     * Clear registries that are filled while the application boots, so every new
     * application starts with a clean slate. They must survive between requests
     * in long-running workers, so they are not cleared on terminate.
     */
    protected function clearStaticRegistries(): void
    {
        Charts::clearRegisteredDatasets();
        Statistics::clearRegisteredCards();
        OnboardingSteps::clearCallbacks();
        Navigation::clearBootCallbacks();
        Template::clearBootRenderHooks();
    }
}
