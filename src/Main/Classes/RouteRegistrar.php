<?php

declare(strict_types=1);

namespace Igniter\Main\Classes;

use FilesystemIterator;
use Igniter\Flame\Pagic\Router;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Flame\Support\RequestCache;
use Igniter\Main\Models\ThemePage;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router as IlluminateRouter;
use Illuminate\Support\Collection;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use WeakMap;

class RouteRegistrar
{
    /** Route action key that marks the routes registered by forThemePages(). */
    public const string THEME_ROUTE = 'igniterThemeRoute';

    /** RequestCache key set when the theme page routes were built during the current request. */
    protected const string THEME_ROUTES_BUILT = 'routeRegistrar.themeRoutesBuilt';

    /**
     * What each router's theme routes were built from: the active theme code, the theme files
     * they depend on, a fingerprint of those files, and the page addresses saved in the database
     * for the active theme and its parent. Keyed by the router (one per worker, or
     * per test application), which keeps its routes between requests. Not by route collection:
     * other code replaces the collection when it rebuilds its own routes.
     *
     * @var WeakMap<IlluminateRouter, array{code: ?string, paths: list<string>, fingerprint: string, permalinks: array<string, array<string, mixed>>}>|null
     */
    protected static ?WeakMap $builtWith = null;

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

        static::builtWith()[$this->router] = $this->describeThemeRoutes();
    }

    /**
     * Forget what the theme routes were built from, so the next request rebuilds them. For changes
     * the stale check cannot see, such as a listener of 'igniter.main.registerRoutes' changing
     * the routes it adds.
     */
    public static function forgetBuiltThemeRoutes(): void
    {
        static::$builtWith = null;
    }

    /**
     * Point the URL generator at the router's current routes. A long-running worker keeps its router
     * between requests, but each request starts with the URL generator the worker booted with, which
     * does not know the routes rebuilt since, by refreshThemePages() or by another package.
     */
    public function shareRoutes(): void
    {
        // The URL generator listens for a new 'routes' instance.
        app()->instance('routes', $this->router->getRoutes());
    }

    /**
     * Builds the theme page routes again for the current request, in place of the ones
     * built before, keeping their position among the other routes.
     *
     * Long-running workers such as Octane build the routes once, when they boot. The routes are
     * rebuilt when they are stale: the active theme changed, or a page or theme.json file of the
     * active theme or its parent was added, removed or changed, or a page address saved in the
     * database changed, so pages added or moved and theme
     * changes are picked up as FPM does. Nothing is done when the routes were built during this
     * request (FPM boots the application in the request it handles) or when the routes are cached.
     */
    public function refreshThemePages(): void
    {
        $existingRoutes = $this->router->getRoutes();
        if (
            app()->routesAreCached()
            || !$existingRoutes instanceof RouteCollection
            || RequestCache::instance()->has(self::THEME_ROUTES_BUILT)
            || !$this->themeRoutesAreStale()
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

    protected function themeRoutesAreStale(): bool
    {
        if (!$built = static::builtWith()[$this->router] ?? null) {
            return true;
        }

        return $built['code'] !== Theme::getActiveCode()
            || $built['fingerprint'] === ''
            || $built['fingerprint'] !== $this->fingerprint($built['paths'])
            || $built['permalinks'] !== $this->savedPermalinks(array_keys($built['permalinks']));
    }

    /**
     * The active theme code, and the page folders, theme.json files and saved page addresses of
     * the active theme and its parent, which the theme routes are built from.
     *
     * @return array{code: ?string, paths: list<string>, fingerprint: string, permalinks: array<string, array<string, mixed>>}
     */
    protected function describeThemeRoutes(): array
    {
        $code = Theme::getActiveCode();
        $paths = [];
        $themeCodes = [];
        $theme = $code ? resolve(ThemeManager::class)->findTheme($code) : null;
        foreach (array_filter([$theme, $theme?->hasParent() ? $theme->getParent() : null]) as $source) {
            $paths[] = $source->getSourcePath().'/_pages';
            $paths[] = $source->getPath().'/theme.json';
            $themeCodes[] = $source->getName();
        }

        $buildStarted = time();
        $fingerprint = $this->fingerprint($paths, $changeTimes);

        // File times count whole seconds, so a file changed again in the second the routes were
        // built from it could keep its time and size. While a file's time falls within the build,
        // record no fingerprint, so the next request checks again. Times in the future (clock
        // skew) are left out: a later change gives such a file a new time anyway.
        $buildEnded = time();
        foreach ($changeTimes as $changedAt) {
            if ($changedAt >= $buildStarted && $changedAt <= $buildEnded) {
                $fingerprint = '';
                break;
            }
        }

        return [
            'code' => $code,
            'paths' => $paths,
            'fingerprint' => $fingerprint,
            'permalinks' => $this->savedPermalinks($themeCodes),
        ];
    }

    /**
     * Page addresses saved from the page builder for pages whose file cannot be written. They
     * replace the address in the page file, so no file changes with them.
     *
     * @param list<string> $themeCodes
     * @return array<string, array<string, mixed>>
     */
    protected function savedPermalinks(array $themeCodes): array
    {
        $permalinks = [];
        foreach ($themeCodes as $themeCode) {
            $permalinks[$themeCode] = ThemePage::permalinksFor($themeCode);
        }

        return $permalinks;
    }

    /**
     * A fingerprint of the files and folders under the paths: their names, modification times
     * and sizes. Stats only, no file is read. $changeTimes is set to their modification times.
     */
    protected function fingerprint(array $paths, ?array &$changeTimes = null): string
    {
        // A worker keeps PHP's stat cache between requests.
        clearstatcache();

        $changeTimes = [];
        $parts = [];
        foreach ($paths as $path) {
            if (is_file($path)) {
                $changeTimes[] = (int)filemtime($path);
                $parts[$path] = filemtime($path).':'.filesize($path);
            } elseif (is_dir($path)) {
                $changeTimes[] = (int)filemtime($path);
                $parts[$path] = (string)filemtime($path);
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST,
                );
                foreach ($files as $file) {
                    $changeTimes[] = (int)$file->getMTime();
                    $parts[$file->getPathname()] = $file->getMTime().':'.$file->getSize();
                }
            } else {
                $parts[$path] = null;
            }
        }

        ksort($parts);

        return md5(serialize($parts));
    }

    /**
     * @return WeakMap<IlluminateRouter, array{code: ?string, paths: list<string>, fingerprint: string, permalinks: array<string, array<string, mixed>>}>
     */
    protected static function builtWith(): WeakMap
    {
        return static::$builtWith ??= new WeakMap;
    }

    protected function getThemePageRoutes(): array|Collection
    {
        if (Igniter::disableThemeRoutes()) {
            return [];
        }

        return resolve(Router::class)->getRouteMap();
    }
}
