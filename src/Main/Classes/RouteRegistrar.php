<?php

declare(strict_types=1);

namespace Igniter\Main\Classes;

use Igniter\Flame\Pagic\Router;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Flame\Support\RequestCache;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router as IlluminateRouter;
use Illuminate\Support\Collection;
use Throwable;

class RouteRegistrar
{
    /** Route action key that marks the routes registered by forThemePages(). */
    public const string THEME_ROUTE = 'igniterThemeRoute';

    /** RequestCache key set when the theme page routes were built during the current request. */
    protected const string THEME_ROUTES_BUILT = 'routeRegistrar.themeRoutesBuilt';

    public function __construct(protected IlluminateRouter $router) {}

    /**
     * Register routes for admin and frontend.
     */
    public function all(): void
    {
        $this->forAssets();
        $this->forThemePages();
    }

    public function forAssets(): void
    {
        $this->router
            ->namespace('Igniter\System\Http\Controllers')
            ->middleware(config('igniter-routes.middleware', []))
            ->domain(config('igniter-routes.domain'))
            ->name('igniter.main.assets')
            ->prefix(Igniter::uri())
            ->group(function(IlluminateRouter $router) {
                $router->get(config('igniter-routes.assetsCombinerUri', '_assets').'/{asset}', 'AssetController');
            });
    }

    public function forThemePages(): void
    {
        RequestCache::instance()->put(self::THEME_ROUTES_BUILT, true);

        // The THEME_ROUTE group attribute is merged into the action of every route in the
        // group, including routes added by 'igniter.main.registerRoutes' listeners.
        $failure = null;
        $this->router->group([
            'middleware' => config('igniter-routes.middleware', []),
            'domain' => config('igniter-routes.domain'),
            'as' => 'igniter.theme.',
            'prefix' => Igniter::uri(),
            self::THEME_ROUTE => true,
        ], function(IlluminateRouter $router) use (&$failure) {
            try {
                foreach ($this->getThemePageRoutes() as $parts) {
                    $route = $router->pagic($parts['uri'], $parts['route'])
                        ->defaults('_file_', $parts['file']);

                    foreach ($parts['defaults'] ?? [] as $key => $value) {
                        $route->defaults($key, $value);
                    }

                    foreach ($parts['constraints'] ?? [] as $key => $value) {
                        $route->where($key, $value);
                    }
                }

                event('igniter.main.registerRoutes', $router);
            } catch (Throwable $throwable) {
                // Rethrown once the group has ended: an exception thrown inside it would leave the
                // group's attributes on the router, which a worker keeps for later requests.
                $failure = $throwable;
            }
        });

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    /**
     * Builds the theme page routes again for the current request, in place of the ones
     * built before, keeping their position among the other routes.
     *
     * Long-running workers such as Octane build the routes once, when they boot. Rebuilding
     * them on every request picks up pages added or moved, and theme changes, as FPM does.
     * Nothing is done when the routes were built during this request (FPM boots the
     * application in the request it handles) or when the routes are cached.
     */
    public function refreshThemePages(): void
    {
        $existingRoutes = $this->router->getRoutes();
        if (
            app()->routesAreCached()
            || !$existingRoutes instanceof RouteCollection
            || RequestCache::instance()->has(self::THEME_ROUTES_BUILT)
        ) {
            return;
        }

        // Register this request's themes (the active theme may have changed) before reading their pages.
        resolve(ThemeManager::class)->bootThemes();

        $otherRoutes = [];
        $position = null;
        foreach ($existingRoutes->getRoutes() as $route) {
            if ($route->getAction(self::THEME_ROUTE)) {
                $position ??= count($otherRoutes);

                continue;
            }

            $otherRoutes[] = $route;
        }

        // Build the theme routes on their own, then put them back among the other routes.
        // A worker keeps its router between requests, so never leave it without its routes.
        try {
            $this->router->setRoutes(new RouteCollection);
            $this->forThemePages();
            $themeRoutes = $this->router->getRoutes()->getRoutes();
        } catch (Throwable $throwable) {
            $this->router->setRoutes($existingRoutes);

            throw $throwable;
        }

        $position ??= count($otherRoutes);
        $routes = new RouteCollection;
        foreach (array_merge(
            array_slice($otherRoutes, 0, $position),
            $themeRoutes,
            array_slice($otherRoutes, $position),
        ) as $route) {
            /** @var Route $route */
            $routes->add($route);
        }

        // Replaces the collection, with its name and action lookups, for route matching and URLs.
        $this->router->setRoutes($routes);
    }

    protected function getThemePageRoutes(): array|Collection
    {
        if (Igniter::disableThemeRoutes()) {
            return [];
        }

        return resolve(Router::class)->getRouteMap();
    }
}
