<?php

declare(strict_types=1);

namespace Igniter\Flame\Pagic;

use Igniter\Flame\Pagic\Cache\FileSystem as FileCache;
use Igniter\Flame\Pagic\Source\SourceResolver;
use Illuminate\Support\ServiceProvider;
use Override;

/**
 * Class PagicServiceProvider
 */
class PagicServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application events.
     */
    public function boot(): void
    {
        Model::setSourceResolver($this->app['pagic.resolver']);

        Model::setEventDispatcher($this->app['events']);

        Model::setCacheManager($this->app['cache']);

        // Clear only the caches filled during a request. Extensions and booted
        // models are registered once per application (see register()) and must
        // survive between requests in long-running workers such as Octane.
        $this->app->terminating(function() {
            Finder::clearInternalCache();
        });
    }

    /**
     * Register the service provider.
     */
    #[Override]
    public function register(): void
    {
        // Start every new application with a clean slate. Statics outlive the
        // application instance (tests, long-running workers).
        Model::clearExtendedClasses();
        Model::clearBootedModels();

        $this->app->singleton('pagic.resolver', fn(): SourceResolver => new SourceResolver);

        // Scoped: the URL map and theme belong to one request (the active theme can change).
        $this->app->scoped(Router::class);

        $this->app->singleton(FileCache::class, fn(): FileCache => new FileCache(config('igniter-pagic.parsedTemplateCachePath')));

        $this->app->alias('pagic', Environment::class);

        // Scoped: it holds request state (see the Octane audit, CORE-17), so each request gets its own.
        $this->app->scoped('pagic', fn(): Environment => new Environment(new Loader, [
            'debug' => config('app.debug', false),
            'cache' => new FileCache(config('view.compiled')),
            'templateClass' => Template::class,
        ]));
    }
}
