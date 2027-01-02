<?php

declare(strict_types=1);

namespace Igniter\System;

use Igniter\Admin\Facades\Template;
use Igniter\Flame\Flash\FlashBag;
use Igniter\Flame\Pagic\Finder;
use Igniter\Flame\Providers\AppServiceProvider;
use Igniter\Flame\Support\Extendable;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Flame\Support\LogViewer;
use Igniter\Flame\Support\RequestCache;
use Igniter\Main\Models\Theme;
use Igniter\System\Actions\ModelAction;
use Igniter\System\Actions\SettingsModel;
use Igniter\System\Classes\ComponentManager;
use Igniter\System\Classes\ControllerAction;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Classes\HubManager;
use Igniter\System\Classes\LanguageManager;
use Igniter\System\Classes\MailBuilder\MailBlockManager;
use Igniter\System\Classes\MailBuilder\MailBuilder;
use Igniter\System\Classes\MailManager;
use Igniter\System\Classes\UpdateManager;
use Igniter\System\Classes\WorkerReloader;
use Igniter\System\Facades\Assets;
use Igniter\System\Health\HealthManager;
use Igniter\System\Http\Middleware\CheckRequirements;
use Igniter\System\Http\Middleware\PoweredBy;
use Igniter\System\Models\Country;
use Igniter\System\Models\Currency;
use Igniter\System\Models\Extension;
use Igniter\System\Models\Language;
use Igniter\System\Models\MailLayout;
use Igniter\System\Models\MailTemplate;
use Igniter\System\Models\RequestLog;
use Igniter\System\Models\Settings;
use Igniter\System\Providers\ConsoleServiceProvider;
use Igniter\System\Providers\EventServiceProvider;
use Igniter\System\Providers\ExtensionServiceProvider;
use Igniter\System\Providers\FormServiceProvider;
use Igniter\System\Providers\HealthServiceProvider;
use Igniter\System\Providers\MailServiceProvider;
use Igniter\System\Providers\PaginationServiceProvider;
use Igniter\System\Providers\PermissionServiceProvider;
use Igniter\System\Providers\ValidationServiceProvider;
use Igniter\User\Facades\AdminAuth;
use Igniter\User\Models\Notification;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ServiceProvider extends AppServiceProvider
{
    /**
     * Register the service provider.
     */
    #[Override]
    public function register(): void
    {
        $this->clearStaticRegistries();
        $this->registerSingletons();
        $this->registerFacadeAliases();

        Igniter::loadControllersFrom(igniter_path('src/System/Http/Controllers'), 'Igniter\\System\\Http\\Controllers');

        Route::pushMiddlewareToGroup('igniter', CheckRequirements::class);
        Route::pushMiddlewareToGroup('igniter', PoweredBy::class);

        $this->app->register(ConsoleServiceProvider::class);
        $this->app->register(ExtensionServiceProvider::class);
        $this->app->register(EventServiceProvider::class);
        $this->app->register(FormServiceProvider::class);
        $this->app->register(MailServiceProvider::class);
        $this->app->register(PaginationServiceProvider::class);
        $this->app->register(PermissionServiceProvider::class);
        $this->app->register(ValidationServiceProvider::class);
        $this->app->register(HealthServiceProvider::class);
        $this->app->register(\Igniter\Admin\ServiceProvider::class);
        $this->app->register(\Igniter\Main\ServiceProvider::class);
    }

    /**
     * Bootstrap the module events.
     */
    public function boot(): void
    {
        $this->loadViewsFrom($this->root.'/resources/views/system', 'igniter.system');
        $this->loadAnonymousComponentFrom('igniter.system::_components.', 'igniter.system');
        $this->loadResourcesFrom($this->root.'/resources', 'igniter');

        $this->definePrunableModels();
        $this->defineEloquentMorphMaps();
        $this->resolveFlashSessionKey();
        $this->clearStaticCacheOnTerminate();
        $this->keepNotificationManagerInWorkers();
        $this->forgetBootValuesInWorkers();
        $this->refreshWorkerBeforeEachJob();

        // Set the timezone when the application boots (console commands, queue workers), then
        // again on every request before it is routed: long-running workers such as Octane
        // boot once, and a change made during one request must not carry into the next.
        // Queue workers do the same before each job, see refreshWorkerBeforeEachJob().
        $this->app->booted(fn() => $this->updateTimezone());
        $this->app['events']->listen(Routing::class, fn() => $this->updateTimezone());

        $this->loadCurrencyConfiguration();
        $this->loadLocalizationConfiguration();
        $this->loadGeocoderConfiguration();

        $this->disableForeignKeysWhileMigrating();

        $this->registerPendingMigrationsWarning();

        $this->app['events']->listen('exception.beforeRender', function($exception, $httpCode, $request) {
            if (Igniter::runningInAdmin()) {
                return;
            }

            if ($exception instanceof ModelNotFoundException || $exception instanceof NotFoundHttpException) {
                RequestLog::createLog();
            }
        });
    }

    /**
     * Foreign key checks stay off for the rest of the request, as seeders and further groups of
     * migrations follow. They are turned back on when it ends, also after a failed migration:
     * long-running workers such as Octane keep their database connection for later requests.
     */
    protected function disableForeignKeysWhileMigrating(): void
    {
        $this->app['events']->listen(MigrationsStarted::class, function() {
            Schema::disableForeignKeyConstraints();

            $connection = DB::getDefaultConnection();
            RequestCache::instance()->remember('system.foreignKeysOff.'.$connection, function() use ($connection): bool {
                app()->terminating(fn() => rescue(fn() => Schema::connection($connection)->enableForeignKeyConstraints()));

                return true;
            });
        });
    }

    protected function registerPendingMigrationsWarning(): void
    {
        $this->app['events']->listen(MigrationsEnded::class, function() {
            resolve(UpdateManager::class)->clearPendingMigrationsCache();
        });

        Template::registerHook('startHeader', function(): string {
            if (
                !AdminAuth::getUser()?->hasPermission('Admin.SystemInfo')
                || request()->routeIs('igniter.system.system')
                || !resolve(UpdateManager::class)->hasPendingMigrations()
            ) {
                return '';
            }

            return View::make('igniter.system::_partials/pending_migrations_alert')->render();
        });
    }

    /**
     * Laravel's notification manager adds an event listener the first time it sends. Octane would
     * make a new manager for every request that sends, and each listener would stay in the worker
     * (see the Octane audit, CORE-23). Loaded when the worker starts, one manager serves them all.
     */
    protected function keepNotificationManagerInWorkers(): void
    {
        $services = Config::get('octane.warm');

        if (is_array($services) && !in_array(ChannelManager::class, $services, true)) {
            Config::set('octane.warm', [...$services, ChannelManager::class]);
        }
    }

    /**
     * An Octane worker can wait a long time for its first request. What it read while booting,
     * such as the settings, is dropped before it starts waiting, so that request reads it again
     * like every later one (see the Octane audit, RA-15).
     */
    protected function forgetBootValuesInWorkers(): void
    {
        // By name: Octane is optional.
        $this->app['events']->listen('Laravel\Octane\Events\WorkerStarting', function(object $event): void {
            $event->app->forgetScopedInstances();
            SettingsModel::clearInternalCache();
            Language::clearInternalCache();
            Language::clearDefaultModels();
        });
    }

    /**
     * A queue worker boots once and has a single request object for as long as it runs. Without
     * this its jobs would keep using the first values looked up and kept in the request's
     * attributes, the languages it has found, and the timezone from when it started
     * (see the Octane audit, QW-05 to QW-07).
     */
    protected function refreshWorkerBeforeEachJob(): void
    {
        $this->app['events']->listen(JobProcessing::class, function(JobProcessing $event): void {
            // Sync jobs run inside the request or job that dispatched them, which still needs its values.
            if ($event->job instanceof SyncJob) {
                return;
            }

            request()->attributes->replace();
            resolve(Settings::class)->resetFieldValues();
            SettingsModel::clearInternalCache();
            Language::clearInternalCache();
            Finder::clearInternalCache();
            $this->updateTimezone();
        });
    }

    protected function updateTimezone()
    {
        $default = Config::get('app.timezone', 'UTC');
        $timezone = Settings::get('timezone', $default);

        // An unknown stored zone makes PHP warn, which fails every request once it is set per request.
        if (!is_string($timezone) || !in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = in_array($default, timezone_identifiers_list(), true) ? $default : 'UTC';
        }

        date_default_timezone_set($timezone);
    }

    /**
     * Register singletons
     */
    protected function registerSingletons()
    {
        // Scoped: it holds request state (see the Octane audit, CORE-17), so each request gets its own.
        $this->app->scoped('assets', fn(): Libraries\Assets => new Libraries\Assets);

        $this->app->singleton('country', fn($app): Libraries\Country => new Libraries\Country);

        $this->app->instance('path.uploads', base_path(Config::get('igniter-system.assets.media.path', 'assets/media/uploads')));

        // Scoped: settings are read from the database once per request, so long-running
        // workers such as Octane see changes made by other workers.
        $this->app->scoped(Settings::class);
        $this->app->singleton(LogViewer::class);

        $this->app->singleton(ComponentManager::class);
        $this->app->singleton(ExtensionManager::class);
        $this->app->singleton(HubManager::class);
        $this->tapSingleton(LanguageManager::class);
        $this->app->singleton(MailManager::class);
        $this->app->singleton(MailBlockManager::class);
        $this->app->singleton(MailBuilder::class);
        $this->app->singleton(UpdateManager::class);
        // Scoped: each request asks for its own reload.
        $this->app->scoped(WorkerReloader::class);
    }

    protected function registerFacadeAliases()
    {
        $loader = AliasLoader::getInstance();

        foreach ([
            'Assets' => Assets::class,
            'Country' => Facades\Country::class,
        ] as $alias => $class) {
            $loader->alias($alias, $class);
        }
    }

    protected function defineEloquentMorphMaps()
    {
        Relation::morphMap([
            'countries' => Country::class,
            'currencies' => Currency::class,
            'extensions' => Extension::class,
            'languages' => Language::class,
            'mail_layouts' => MailLayout::class,
            'mail_templates' => MailTemplate::class,
            'settings' => Settings::class,
            'themes' => Theme::class,
        ]);
    }

    protected function loadCurrencyConfiguration()
    {
        Event::listen('currency.beforeRegister', function() {
            app('config')->set('igniter-currency.default', Currency::getDefault()->currency_code ?? 'GBP');
            app('config')->set('igniter-currency.converter', setting('currency_converter.api', 'openexchangerates'));
            app('config')->set('igniter-currency.converters.openexchangerates.apiKey', setting('currency_converter.oer.apiKey'));
            app('config')->set('igniter-currency.converters.fixerio.apiKey', setting('currency_converter.fixerio.apiKey'));
            app('config')->set('igniter-currency.ratesCacheDuration', setting('currency_converter.refreshInterval'));
            app('config')->set('igniter-currency.model', Currency::class);
        });
    }

    protected function loadLocalizationConfiguration()
    {
        $this->app->resolving('translator.localization', function($localization, Application $app) {
            $app['config']->set('localization.locale', Language::getDefault()->code ?? $app['config']['app.locale']);
            $app['config']->set('localization.supportedLocales', params('supported_languages', []) ?: ['en']);
            $app['config']->set('localization.detectBrowserLocale', (bool)setting('detect_language', false));
        });
    }

    protected function loadGeocoderConfiguration()
    {
        $this->app->resolving('geocoder', function($geocoder, Application $app) {
            $app['config']->set('igniter-geocoder.default', setting('default_geocoder', 'nominatim'));

            $region = $app['country']->getCountryCodeById(Country::getDefaultKey());
            $app['config']->set('igniter-geocoder.providers.google.region', $region);
            $app['config']->set('igniter-geocoder.providers.nominatim.region', $region);

            $app['config']->set('igniter-geocoder.providers.google.apiKey', setting('maps_server_api_key') ?: setting('maps_api_key'));
            $app['config']->set('igniter-geocoder.precision', setting('geocoder_boundary_precision', 8));
        });
    }

    protected function resolveFlashSessionKey()
    {
        $this->app->resolving('flash', function(FlashBag $flash) {
            $flash->setSessionKey(Igniter::runningInAdmin() ? 'flash_data_admin' : 'flash_data_main');
        });
    }

    protected function definePrunableModels()
    {
        Igniter::prunableModel([
            Notification::class,
            RequestLog::class,
        ]);
    }

    /**
     * Clear registries that are filled while the application boots, so every new
     * application starts with a clean slate. Statics outlive the application
     * instance (tests, long-running workers), so they are cleared here instead of
     * after each request, which would wipe them for the next request.
     */
    protected function clearStaticRegistries(): void
    {
        ModelAction::extensionClearCallbacks();
        ControllerAction::extensionClearCallbacks();
        Extendable::clearExtendedClasses();
        Settings::clearInternalCache();
        HealthManager::clearCallbacks();
    }

    /**
     * Clear caches that are filled during a request.
     */
    protected function clearStaticCacheOnTerminate()
    {
        $this->app->terminating(function() {
            Assets::clearInternalCache();
            SettingsModel::clearInternalCache();
            Language::clearInternalCache();
            Language::clearDefaultModels();
        });
    }
}
