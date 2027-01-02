<?php

declare(strict_types=1);

namespace Igniter\Tests\System;

use Igniter\Admin\Classes\MainMenuItem;
use Igniter\Admin\Classes\Navigation;
use Igniter\Admin\Classes\OnboardingSteps;
use Igniter\Admin\Classes\Template;
use Igniter\Admin\Classes\Widgets;
use Igniter\Admin\DashboardWidgets\Charts;
use Igniter\Admin\DashboardWidgets\Statistics;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Providers\FormServiceProvider;
use Igniter\Admin\Providers\MenuItemServiceProvider;
use Igniter\Admin\ServiceProvider as AdminServiceProvider;
use Igniter\Flame\Database\Attach\Manipulator;
use Igniter\Flame\Database\Attach\MediaAdder;
use Igniter\Flame\Filesystem\Filesystem;
use Igniter\Flame\Pagic\Model as PagicModel;
use Igniter\Flame\Pagic\PagicServiceProvider;
use Igniter\Flame\Pagic\Router as PagicRouter;
use Igniter\Flame\Support\Extendable;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Flame\Translation\Models\Translation;
use Igniter\Main\Classes\MainController;
use Igniter\Main\Classes\MediaItem;
use Igniter\Main\Classes\RouteRegistrar;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Events\ThemeGetActiveEvent;
use Igniter\Main\Models\Theme as ThemeModel;
use Igniter\Main\Models\ThemePage;
use Igniter\Main\Template\Page;
use Igniter\Main\Traits\UsesPage;
use Igniter\System\Actions\ModelAction;
use Igniter\System\Classes\ControllerAction;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Classes\HubManager;
use Igniter\System\Health\Checks\PhpCheck;
use Igniter\System\Health\HealthManager;
use Igniter\System\Helpers\ViewHelper;
use Igniter\System\Models\Country;
use Igniter\System\Models\Language;
use Igniter\System\Models\MailLayout;
use Igniter\System\Models\MailPartial;
use Igniter\System\Models\Page as StaticPage;
use Igniter\System\Models\RequestLog;
use Igniter\System\Models\Settings;
use Igniter\System\ServiceProvider as SystemServiceProvider;
use Igniter\Tests\Flame\Database\Fixtures\TestModelForMedia;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Routing\Events\Routing;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function staticValue(string $class, string $property): mixed
{
    return (new ReflectionProperty($class, $property))->getValue();
}

function instanceValue(object $object, string $property): mixed
{
    return (new ReflectionProperty($object, $property))->getValue($object);
}

function bootTimeRegistries(): array
{
    return [
        'extendable' => count(staticValue(Extendable::class, 'extendableCallbacks')),
        'modelAction' => count(staticValue(ModelAction::class, 'extensionCallbacks')),
        'controllerAction' => count(staticValue(ControllerAction::class, 'extensionCallbacks')),
        'settings' => count(staticValue(Settings::class, 'callbacks')),
        'charts' => count(staticValue(Charts::class, 'registeredDatasets')),
        'statistics' => count(staticValue(Statistics::class, 'registeredCards')),
        'onboarding' => count(staticValue(OnboardingSteps::class, 'callbacks')),
        'pagicBooted' => count(staticValue(PagicModel::class, 'booted')),
        'navigationBoot' => count(staticValue(Navigation::class, 'bootCallbacks')),
        'templateBoot' => count(staticValue(Template::class, 'bootRenderHooks')),
        'healthChecks' => count(staticValue(HealthManager::class, 'callbacks')),
    ];
}

/**
 * Runs the callback as if the application were still booting, as extension boot() methods do.
 */
function whileBooting(callable $callback): void
{
    $booted = new ReflectionProperty(app(), 'booted');
    $booted->setValue(app(), false);

    try {
        $callback();
    } finally {
        $booted->setValue(app(), true);
    }
}

/**
 * Ends the current request the way long-running workers do: scoped instances are forgotten.
 */
function endRequest(): void
{
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
}

/**
 * Starts the next request the way long-running workers do: scoped instances of the previous
 * request are forgotten, the new request is bound and the router starts routing it.
 */
function nextRequest(string $uri = '/'): Request
{
    endRequest();

    app()->instance('request', $request = Request::create($uri));
    Event::dispatch(new Routing($request));

    return $request;
}

/**
 * Changes a setting the way another worker would: straight in the database.
 */
function changeSettingElsewhere(string $item, mixed $value, string $group = 'config'): void
{
    Settings::query()->updateOrInsert(['sort' => $group, 'item' => $item], ['value' => Settings::encodeValue($value)]);
}

function fillBootTimeRegistries(): void
{
    Page::extend(fn() => null);
    ModelAction::extensionExtendCallback(fn() => null);
    ControllerAction::extensionExtendCallback(fn() => null);
    Settings::registerCallback(fn() => null);
    Charts::registerDatasets(fn() => []);
    Statistics::registerCards(fn() => []);
    OnboardingSteps::registerCallback(fn() => null);
    HealthManager::registerCallback(fn() => null);
    whileBooting(function(): void {
        resolve('admin.menu')->registerCallback(fn() => null);
        resolve('admin.template')->registerHook('endBody', fn(): string => '');
    });
    new Page;
}

it('keeps boot-time registries after a request terminates', function() {
    fillBootTimeRegistries();
    $before = bootTimeRegistries();

    app()->terminate();

    expect(bootTimeRegistries())->toBe($before)
        ->and(array_filter($before))->toHaveCount(count($before));
});

it('clears boot-time registries when a new application registers', function() {
    fillBootTimeRegistries();

    (new ReflectionMethod(SystemServiceProvider::class, 'clearStaticRegistries'))
        ->invoke(new SystemServiceProvider(app()));
    (new ReflectionMethod(AdminServiceProvider::class, 'clearStaticRegistries'))
        ->invoke(new AdminServiceProvider(app()));
    (new PagicServiceProvider(app()))->register();

    expect(bootTimeRegistries())->toBe([
        'extendable' => 0,
        'modelAction' => 0,
        'controllerAction' => 0,
        'settings' => 0,
        'charts' => 0,
        'statistics' => 0,
        'onboarding' => 0,
        'pagicBooted' => 0,
        'navigationBoot' => 0,
        'templateBoot' => 0,
        'healthChecks' => 0,
    ]);
});

it('registers admin menus and widgets when the application boots outside the admin area', function() {
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturnFalse();
    app()->detectEnvironment(fn(): string => 'production');
    AdminMenu::swap($navigation = new Navigation);
    app()->instance(Widgets::class, $widgets = new Widgets(resolve(ExtensionManager::class)));
    OnboardingSteps::clearCallbacks();

    (new MenuItemServiceProvider(app()))->register();
    (new FormServiceProvider(app()))->register();

    expect(app()->runningUnitTests())->toBeFalse()
        ->and(instanceValue($navigation, 'callbacks'))->toHaveCount(2)
        ->and(instanceValue($widgets, 'dashboardWidgetCallbacks'))->toHaveCount(1)
        ->and(instanceValue($widgets, 'bulkActionWidgetCallbacks'))->toHaveCount(1)
        ->and(instanceValue($widgets, 'formWidgetCallbacks'))->toHaveCount(1)
        ->and(staticValue(OnboardingSteps::class, 'callbacks'))->toHaveCount(1);
});

it('adds admin assets only when assets are resolved during an admin request', function(bool $inAdmin) {
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturn($inAdmin);
    app()->forgetInstance('assets');

    $paths = instanceValue(resolve('assets'), 'registeredPaths');

    expect(in_array(public_path('vendor/igniter'), $paths, true))->toBe($inAdmin);
})->with([
    'admin request' => [true],
    'storefront request' => [false],
]);

it('logs not found requests only outside the admin area', function(bool $inAdmin) {
    Igniter::partialMock()->shouldReceive('runningInAdmin')->andReturn($inAdmin);
    RequestLog::query()->delete();

    Event::dispatch('exception.beforeRender', [new NotFoundHttpException, 404, request()]);

    expect(RequestLog::query()->count())->toBe($inAdmin ? 0 : 1);
})->with([
    'admin request' => [true],
    'storefront request' => [false],
]);

it('keeps admin render hooks registered while booting and drops page state between requests', function(): void {
    whileBooting(fn() => resolve('admin.template')->registerHook('endBody', fn(): string => '[boot-hook]'));

    $template = resolve('admin.template');
    $template->setTitle('Request one');
    $template->setHeading('Request one');
    $template->setButton('Save');
    $template->setBlock('body', '<p>request one</p>');
    $template->registerHook('endBody', fn(): string => '[request-hook]');
    expect((string)$template->renderHook('endBody'))->toBe('[boot-hook][request-hook]');

    endRequest();

    $next = resolve('admin.template');
    expect($next)->not->toBe($template)
        ->and($next->getTitle())->toBeNull()
        ->and($next->getHeading())->toBeNull()
        ->and($next->getButtonList())->toBe('')
        ->and($next->blocks)->toBe([])
        ->and((string)$next->renderHook('endBody'))->toBe('[boot-hook]');
});

it('keeps admin menu callbacks registered while booting and drops menu state between requests', function(): void {
    whileBooting(fn() => resolve('admin.menu')->registerCallback(function(Navigation $manager): void {
        $manager->registerMainItems([MainMenuItem::link('boot-item')]);
    }));

    $menu = resolve('admin.menu');
    $menu->setContext('orders', 'sales');
    $menu->setPreviousUrl('orders');
    $menu->registerCallback(function(Navigation $manager): void {
        $manager->registerMainItems([MainMenuItem::link('request-item')]);
    });
    expect($menu->getMainItems())->toHaveKeys(['boot-item', 'request-item']);

    endRequest();

    $next = resolve('admin.menu');
    expect($next)->not->toBe($menu)
        ->and($next->isActiveNavItem('orders'))->toBeFalse()
        ->and($next->getPreviousUrl())->toBeNull()
        ->and($next->getMainItems())->toHaveKey('boot-item')
        ->and($next->getMainItems())->not->toHaveKey('request-item');
});

it('gives each request its own storefront controller', function(): void {
    $controller = new MainController;
    expect(controller())->toBe($controller);

    endRequest();

    expect(controller())->not->toBe($controller);
});

it('reads the default model again on the next request', function(): void {
    $first = Country::factory()->createQuietly();
    $second = Country::factory()->createQuietly();
    $first->makeDefault();
    expect(Country::getDefaultKey())->toBe($first->getKey());

    // Another worker makes the second country the default.
    Country::query()->whereKey($first->getKey())->update(['is_default' => 0]);
    Country::query()->whereKey($second->getKey())->update(['is_default' => 1]);

    endRequest();

    expect(Country::getDefaultKey())->toBe($second->getKey());
});

it('forgets the remembered default model when another model is made the default', function(): void {
    $first = Country::factory()->createQuietly();
    $second = Country::factory()->createQuietly();
    $first->makeDefault();
    expect(Country::getDefaultKey())->toBe($first->getKey());

    $second->makeDefault();

    expect(Country::getDefaultKey())->toBe($second->getKey());
});

it('reads settings again on the next request', function(): void {
    Settings::set('site_name', 'First Site');
    expect(Settings::get('site_name'))->toBe('First Site');

    changeSettingElsewhere('site_name', 'Second Site');

    endRequest();

    expect(Settings::get('site_name'))->toBe('Second Site');
});

it('reads settings again on the first request of a worker', function(): void {
    Settings::set('site_name', 'At boot');
    expect(setting('site_name'))->toBe('At boot');
    $default = Language::getDefault();

    // Octane dispatches this once the worker has booted, before it waits for requests.
    Event::dispatch('Laravel\Octane\Events\WorkerStarting', [(object)['app' => app()]]);
    changeSettingElsewhere('site_name', 'Changed while idle');

    app()->instance('request', $request = Request::create('/'));
    Event::dispatch(new Routing($request));

    expect(setting('site_name'))->toBe('Changed while idle')
        ->and(View::shared('site_name'))->toBe('Changed while idle')
        ->and(Language::getDefault())->not->toBe($default);
});

it('sets the timezone from the settings on every request', function(): void {
    $timezone = date_default_timezone_get();

    try {
        Settings::set('timezone', 'Europe/Paris');
        nextRequest();
        expect(date_default_timezone_get())->toBe('Europe/Paris');

        // A change made during one request does not carry into the next.
        date_default_timezone_set('Asia/Tokyo');
        nextRequest();
        expect(date_default_timezone_get())->toBe('Europe/Paris');

        changeSettingElsewhere('timezone', 'America/New_York');
        nextRequest();
        expect(date_default_timezone_get())->toBe('America/New_York');

        // An unknown stored zone falls back to the app timezone instead of failing the request.
        config(['app.timezone' => 'Europe/Berlin']);
        changeSettingElsewhere('timezone', 'Not/AZone');
        nextRequest();
        expect(date_default_timezone_get())->toBe('Europe/Berlin');
    } finally {
        date_default_timezone_set($timezone);
    }
});

it('shares the current site name and logo with views on every request', function(): void {
    Settings::set(['site_name' => 'First Site', 'site_logo' => 'first.png']);
    nextRequest();
    expect(View::shared('site_name'))->toBe('First Site')
        ->and(View::shared('site_logo'))->toBe('first.png');

    changeSettingElsewhere('site_name', 'Second Site');
    changeSettingElsewhere('site_logo', 'second.png');
    nextRequest();

    expect(View::shared('site_name'))->toBe('Second Site')
        ->and(View::shared('site_logo'))->toBe('second.png');
});

it('reads global view variables again on the next request', function(): void {
    View::share('lifecycle_var', 'one');
    expect(ViewHelper::getGlobalVars()['lifecycle_var'])->toBe('one');

    View::share('lifecycle_var', 'two');
    endRequest();

    expect(ViewHelper::getGlobalVars()['lifecycle_var'])->toBe('two');
});

it('finds a mail layout created after the layout codes were read', function(): void {
    MailLayout::listCodes();

    $layout = MailLayout::factory()->create(['code' => 'lifecycle_layout']);
    expect(MailLayout::getIdFromCode('lifecycle_layout'))->toBe($layout->getKey());

    // Another worker adds a layout.
    $otherId = MailLayout::query()->insertGetId(['name' => 'Other', 'code' => 'lifecycle_other', 'status' => 1]);
    endRequest();

    expect(MailLayout::getIdFromCode('lifecycle_other'))->toBe($otherId);
});

it('reads static pages and page options again on the next request', function(): void {
    $user = new class
    {
        use UsesPage;
    };
    $page = StaticPage::factory()->create(['permalink_slug' => 'first-slug', 'status' => 1]);
    expect($user->getStaticPagePermalink($page->getKey()))->toBe('first-slug')
        ->and($user::getStaticPageOptions())->toHaveKey('first-slug');

    // Another worker changes the page and adds one.
    StaticPage::query()->whereKey($page->getKey())->update(['permalink_slug' => 'second-slug']);
    $other = StaticPage::factory()->create(['status' => 1]);
    endRequest();

    expect($user->getStaticPagePermalink($page->getKey()))->toBe('second-slug')
        ->and($user::getStaticPageOptions())->toHaveKey($other->permalink_slug);
});

it('reads the media file types from config on every request', function(): void {
    config(['igniter-system.assets.media.imageExtensions' => ['jpg']]);
    expect((new MediaItem('photo.xyz', 1, null, MediaItem::TYPE_FILE, null))->fileType)
        ->toBe(MediaItem::FILE_TYPE_DOCUMENT);

    config(['igniter-system.assets.media.imageExtensions' => ['jpg', 'xyz']]);
    endRequest();

    expect((new MediaItem('photo.xyz', 1, null, MediaItem::TYPE_FILE, null))->fileType)
        ->toBe(MediaItem::FILE_TYPE_IMAGE);
});

it('keeps no request data in static properties', function(string $class, string $property): void {
    expect(property_exists($class, $property))->toBeFalse();
})->with([
    'mail layout codes' => [MailLayout::class, 'codeCache'],
    'mail partial codes' => [MailPartial::class, 'codeCache'],
    'global view variables' => [ViewHelper::class, 'globalVarCache'],
    'media image extensions' => [MediaItem::class, 'imageExtensions'],
    'php cli data' => [PhpCheck::class, 'cliData'],
]);

it('saves media attached to an unsaved model without adding listeners to the model class', function(): void {
    Storage::fake('media');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    new TestModelForMedia; // boots the model's own listeners
    $event = 'eloquent.created: '.TestModelForMedia::class;
    $listeners = count(Event::getRawListeners()[$event] ?? []);

    foreach (['first.jpg', 'second.jpg'] as $fileName) {
        $model = new TestModelForMedia;
        $file = UploadedFile::fake()->image($fileName);
        app(MediaAdder::class)
            ->on($model->newMediaInstance())
            ->useDisk('media')
            ->performedOn($model)
            ->fromFile($file);

        $model->save();

        expect($model->media()->count())->toBe(1);

        endRequest();
    }

    expect(count(Event::getRawListeners()[$event] ?? []))->toBe($listeners);
});

it('uses the carte key stored by another request', function(): void {
    config(['app.url' => 'https://example.com', 'igniter-system.carteKey' => 'boot-key-123']);
    Http::fake(['https://api.tastyigniter.com/v2/items' => Http::response(['data' => []])]);
    $authorization = function(): array {
        /** @var ClientRequest $request */
        $request = Http::recorded()->last()[0];

        return $request->header('Authorization');
    };

    changeSettingElsewhere('carte_key', 'stored-key-123', 'prefs');
    endRequest();
    resolve(HubManager::class)->listItems();
    expect($authorization())->toBe(['Bearer stored-key-123']);

    // The key is cleared in another request.
    changeSettingElsewhere('carte_key', null, 'prefs');
    endRequest();
    resolve(HubManager::class)->listItems();
    expect($authorization())->toBe([]);
});

/**
 * Makes a child theme of tests-theme in a temporary folder, found by every new theme manager.
 */
function makeLifecycleTheme(): string
{
    $path = sys_get_temp_dir().'/igniter-lifecycle-themes-'.uniqid();
    mkdir($path.'/lifecycle-theme/_pages', 0777, true);
    file_put_contents($path.'/lifecycle-theme/theme.json', json_encode([
        'code' => 'lifecycle-theme',
        'name' => 'Lifecycle Theme',
        'description' => 'Child theme used by the lifecycle tests',
        'author' => 'TastyIgniter Dev Team',
        'version' => '1.0.0',
        'parent' => 'tests-theme',
    ]));

    app()->afterResolving(ThemeManager::class, fn(ThemeManager $manager) => $manager->addDirectory($path));
    app()->forgetInstance(ThemeManager::class);

    return $path.'/lifecycle-theme';
}

function writeThemePage(string $themePath, string $fileName, string $permalink): void
{
    $file = $themePath.'/_pages/'.$fileName.'.blade.php';
    file_put_contents($file, "---\ntitle: 'Lifecycle page'\npermalink: '{$permalink}'\nlayout: default\n---\n<div>Lifecycle page</div>\n");
    // Pagic caches parsed files by modification time.
    touch($file, time() + random_int(10, 1000));
}

/**
 * Makes the given theme the active theme, as changing it in the admin would.
 */
function activateTheme(string &$activeTheme): void
{
    Event::forget(ThemeGetActiveEvent::eventName());
    Event::listen(ThemeGetActiveEvent::eventName(), function() use (&$activeTheme): string {
        return $activeTheme;
    });
}

/**
 * @return list<\Illuminate\Routing\Route>
 */
function themeRoutesFor(string $uri): array
{
    return array_values(array_filter(
        app('router')->getRoutes()->getRoutes(),
        fn($route): bool => $route->uri() === $uri,
    ));
}

it('routes theme pages added or moved after the routes were first built', function(): void {
    $themePath = makeLifecycleTheme();
    $activeTheme = 'lifecycle-theme';
    activateTheme($activeTheme);

    try {
        nextRequest();
        expect(Route::has('igniter.theme.lifecycle-page'))->toBeFalse();

        // A page is added in the admin, by this or another worker.
        writeThemePage($themePath, 'lifecycle-page', '/lifecycle-page');
        nextRequest();

        expect(themeRoutesFor('lifecycle-page'))->toHaveCount(1)
            ->and(route('igniter.theme.lifecycle-page'))->toEndWith('/lifecycle-page')
            ->and(page_url('lifecycle-page'))->toEndWith('/lifecycle-page');

        // Its permalink changes.
        writeThemePage($themePath, 'lifecycle-page', '/lifecycle-moved');
        nextRequest();

        expect(themeRoutesFor('lifecycle-page'))->toBeEmpty()
            ->and(themeRoutesFor('lifecycle-moved'))->toHaveCount(1)
            ->and(route('igniter.theme.lifecycle-page'))->toEndWith('/lifecycle-moved')
            ->and(app('router')->getRoutes()->match(Request::create('/lifecycle-moved'))->getName())
            ->toBe('igniter.theme.lifecycle-page');
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
});

it('routes theme pages whose address is changed in the database', function(string $themeCode): void {
    $themePath = makeLifecycleTheme();
    writeThemePage($themePath, 'lifecycle-page', '/lifecycle-page');
    $activeTheme = 'lifecycle-theme';
    activateTheme($activeTheme);
    // Saved the way another worker would: straight in the database, without touching the file.
    $saveAddress = function(string $permalink) use ($themeCode): void {
        ThemePage::query()->updateOrInsert(
            ['theme_code' => $themeCode, 'page_code' => 'lifecycle-page'],
            ['settings' => json_encode(['permalink' => $permalink])],
        );
    };
    settleLifecycleTheme($themePath);

    try {
        nextRequest();
        expect(themeRoutesFor('lifecycle-page'))->toHaveCount(1);

        foreach (['saved-address', 'changed-address'] as $address) {
            $saveAddress('/'.$address);
            nextRequest();

            expect(themeRoutesFor('lifecycle-page'))->toBeEmpty()
                ->and(themeRoutesFor($address))->toHaveCount(1)
                ->and(route('igniter.theme.lifecycle-page'))->toEndWith('/'.$address)
                ->and(page_url('lifecycle-page'))->toEndWith('/'.$address);
        }

        // Nothing changed: the routes are kept.
        $routes = app('router')->getRoutes();
        nextRequest();
        expect(app('router')->getRoutes())->toBe($routes);

        ThemePage::query()->where('theme_code', $themeCode)->delete();
        nextRequest();

        expect(themeRoutesFor('changed-address'))->toBeEmpty()
            ->and(themeRoutesFor('lifecycle-page'))->toHaveCount(1);
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
})->with(['active theme' => 'lifecycle-theme', 'parent theme' => 'tests-theme']);

it('uses the theme activated after the first request', function(): void {
    $themePath = makeLifecycleTheme();
    writeThemePage($themePath, 'lifecycle-page', '/lifecycle-page');
    $activeTheme = 'tests-theme';
    activateTheme($activeTheme);
    $finder = View::getFinder();

    try {
        nextRequest();
        expect(resolve(ThemeManager::class)->getActiveTheme()->getName())->toBe('tests-theme')
            ->and(PagicModel::getSourceResolver()->getDefaultSourceName())->toBe('tests-theme')
            ->and(Route::has('igniter.theme.lifecycle-page'))->toBeFalse();

        $activeTheme = 'lifecycle-theme';
        nextRequest();

        expect(resolve(ThemeManager::class)->getActiveTheme()->getName())->toBe('lifecycle-theme')
            ->and(PagicModel::getSourceResolver()->getDefaultSourceName())->toBe('lifecycle-theme')
            ->and(resolve(PagicRouter::class)->url('lifecycle-page'))->toBe('/lifecycle-page')
            ->and(Route::has('igniter.theme.lifecycle-page'))->toBeTrue()
            // The child theme overrides its parent's views.
            ->and($finder->getHints()['tests-theme'][0])->toBe(realpath($themePath));

        $activeTheme = 'tests-theme';
        nextRequest();

        expect(resolve(ThemeManager::class)->getActiveTheme()->getName())->toBe('tests-theme')
            ->and(PagicModel::getSourceResolver()->getDefaultSourceName())->toBe('tests-theme')
            ->and(Route::has('igniter.theme.lifecycle-page'))->toBeFalse()
            ->and($finder->getHints()['tests-theme'])->not->toContain(realpath($themePath));
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
});

it('does not grow theme registrations over many requests', function(): void {
    $counts = function(): array {
        $files = resolve(Filesystem::class);
        $afterResolving = (new ReflectionProperty(app(), 'afterResolvingCallbacks'))->getValue(app());

        return [
            'routes' => count(app('router')->getRoutes()->getRoutes()),
            'viewHints' => count(View::getFinder()->getHints()['tests-theme'] ?? []),
            'pathSymbols' => count($files->pathSymbols['tests-theme'] ?? []),
            'publishGroups' => count(ServiceProvider::$publishGroups['igniter-assets'] ?? []),
            'sources' => count(instanceValue(PagicModel::getSourceResolver(), 'sources')),
            'filesystemCallbacks' => count($afterResolving[Filesystem::class] ?? []),
        ];
    };

    nextRequest();
    $first = $counts();

    foreach (range(1, 3) as $ignored) {
        nextRequest();
    }

    expect($counts())->toBe($first)
        ->and($first['routes'])->toBeGreaterThan(0)
        ->and($first['viewHints'])->toBeGreaterThan(0)
        ->and($first['pathSymbols'])->toBeGreaterThan(0);
});

it('reads theme data and page settings again on the next request', function(): void {
    $theme = resolve(ThemeManager::class)->findTheme('tests-theme');
    $model = ThemeModel::forTheme($theme);
    ThemePage::saveSettings('tests-theme', 'components', ['title' => 'First title']);
    expect(ThemePage::settingsFor('tests-theme', 'components'))->toBe(['title' => 'First title']);

    // Another worker changes the theme data and the page settings.
    ThemeModel::query()->whereKey($model->getKey())->update(['data' => json_encode(['lifecycle' => 'changed'])]);
    ThemePage::query()->where('theme_code', 'tests-theme')->where('page_code', 'components')
        ->update(['settings' => json_encode(['title' => 'Second title'])]);
    endRequest();

    $theme = resolve(ThemeManager::class)->findTheme('tests-theme');
    expect(ThemeModel::forTheme($theme)->getThemeData())->toBe(['lifecycle' => 'changed'])
        ->and(ThemePage::settingsFor('tests-theme', 'components'))->toBe(['title' => 'Second title']);
});

it('links to pages added in an earlier request', function(): void {
    $themePath = makeLifecycleTheme();
    settleLifecycleTheme($themePath);
    $activeTheme = 'lifecycle-theme';
    activateTheme($activeTheme);
    nextRequest();
    $bootUrl = clone resolve('url');
    // Octane gives every request a copy of the URL generator the worker booted with.
    $nextOctaneRequest = function() use ($bootUrl): void {
        app()->instance('url', clone $bootUrl);
        nextRequest();
    };

    try {
        writeThemePage($themePath, 'lifecycle-linked', '/lifecycle-linked');
        settleLifecycleTheme($themePath);

        $nextOctaneRequest();
        expect(resolve('url')->route('igniter.theme.lifecycle-linked', absolute: false))->toBe('/lifecycle-linked');

        $nextOctaneRequest();
        expect(resolve('url')->route('igniter.theme.lifecycle-linked', absolute: false))->toBe('/lifecycle-linked');

        // Another package replaces the routes, as the static pages extension does.
        $routes = new RouteCollection;
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $routes->add($route);
        }

        $routes->add(Route::get('lifecycle-static', fn() => '')->name('lifecycle.static'));
        app('router')->setRoutes($routes);

        $nextOctaneRequest();
        expect(resolve('url')->route('lifecycle.static', absolute: false))->toBe('/lifecycle-static');
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
});

it('does not build theme routes twice in the request that booted the application', function(): void {
    app()->forgetInstance(PagicRouter::class);
    $before = count(app('router')->getRoutes()->getRoutes());
    $collection = app('router')->getRoutes();

    // FPM: the routes were built while this request booted the application.
    Event::dispatch(new Routing(request()));

    expect(app('router')->getRoutes())->toBe($collection)
        ->and(count(app('router')->getRoutes()->getRoutes()))->toBe($before);
});

it('keeps the routes when rebuilding the theme routes fails', function(): void {
    nextRequest();
    $routes = app('router')->getRoutes();
    Event::listen('igniter.main.registerRoutes', fn() => throw new RuntimeException('Broken page'));
    RouteRegistrar::forgetBuiltThemeRoutes();

    expect(fn() => nextRequest())->toThrow(RuntimeException::class, 'Broken page')
        ->and(app('router')->getRoutes())->toBe($routes)
        ->and(app('router')->getGroupStack())->toBe([]);
});

/**
 * Dates the theme's folders and theme.json a few seconds back, as files changed before the
 * current second: a file changed within the second the routes are built is checked again.
 */
function settleLifecycleTheme(string $themePath): void
{
    foreach ([$themePath.'/_pages', $themePath.'/theme.json'] as $path) {
        touch($path, time() - 10);
    }
}

it('keeps the theme routes while the theme and its pages are unchanged', function(): void {
    $themePath = makeLifecycleTheme();
    writeThemePage($themePath, 'lifecycle-page', '/lifecycle-page');
    settleLifecycleTheme($themePath);
    $activeTheme = 'lifecycle-theme';
    activateTheme($activeTheme);

    try {
        nextRequest();
        $routes = app('router')->getRoutes();

        nextRequest();
        nextRequest();
        expect(app('router')->getRoutes())->toBe($routes);

        // Another package rebuilds its own routes into a new collection: no theme rebuild follows.
        $replaced = new RouteCollection;
        foreach ($routes->getRoutes() as $route) {
            $replaced->add($route);
        }

        app('router')->setRoutes($replaced);
        nextRequest();
        expect(app('router')->getRoutes())->toBe($replaced);
        $routes = $replaced;

        // A page file changed outside the admin, for example by a deploy.
        writeThemePage($themePath, 'lifecycle-other', '/lifecycle-other');
        settleLifecycleTheme($themePath);
        nextRequest();
        expect(app('router')->getRoutes())->not->toBe($routes)
            ->and(Route::has('igniter.theme.lifecycle-other'))->toBeTrue();

        $routes = app('router')->getRoutes();
        nextRequest();
        expect(app('router')->getRoutes())->toBe($routes);
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
});

it('routes a page changed in the same second the theme routes were built from it', function(): void {
    $themePath = makeLifecycleTheme();
    $activeTheme = 'lifecycle-theme';
    activateTheme($activeTheme);
    $page = $themePath.'/_pages/lifecycle-page.blade.php';

    try {
        // The page must be built and changed within one second: start at the beginning of one,
        // and try again when a slow moment takes longer.
        $attempts = 0;
        do {
            time_sleep_until(floor(microtime(true)) + 1);
            $changedAt = time();
            writeThemePage($themePath, 'lifecycle-page', '/lifecycle-aaaa');
            touch($page, $changedAt);
            touch(dirname($page), $changedAt);
            nextRequest();
            expect(Route::has('igniter.theme.lifecycle-page'))->toBeTrue();

            // Same size and the same modification time: only the content changed.
            writeThemePage($themePath, 'lifecycle-page', '/lifecycle-bbbb');
            touch($page, $changedAt);
        } while (time() !== $changedAt && ++$attempts < 5);

        expect(time())->toBe($changedAt);
        nextRequest();

        expect(app('router')->getRoutes()->match(Request::create('/lifecycle-bbbb'))->getName())
            ->toBe('igniter.theme.lifecycle-page');
    } finally {
        File::deleteDirectory(dirname($themePath));
    }
});

it('gives each request its own instance of the services that hold request state', function(string $abstract): void {
    // Resolved while the worker boots, as adding one to octane.warm would do.
    $first = resolve($abstract);

    nextRequest();

    expect(resolve($abstract))->not->toBe($first);
})->with([
    'flash' => ['flash'],
    'currency' => ['currency'],
    'form' => ['form'],
    'translator.localization' => ['translator.localization'],
    'geocoder' => ['geocoder'],
    'assets' => ['assets'],
    'pagic' => ['pagic'],
    'MediaAdder' => [MediaAdder::class],
    'Manipulator' => [Manipulator::class],
]);

it('starts a new image manipulation without the previous temporary file', function(): void {
    $manipulator = resolve(Manipulator::class);
    (new ReflectionProperty($manipulator, 'tempFilePath'))->setValue($manipulator, '/tmp/previous.jpg');

    $manipulator->useFile('next.jpg');

    expect((new ReflectionProperty($manipulator, 'tempFilePath'))->getValue($manipulator))->toBeNull();
});

it('shows a translation edited elsewhere on the next request', function(): void {
    $key = 'igniter::default.text_octane_check';
    Translation::create([
        'locale' => 'en', 'namespace' => 'igniter', 'group' => 'default', 'item' => 'text_octane_check', 'text' => 'First',
    ]);
    expect(__($key))->toBe('First');

    // Another worker saves the change: it clears the shared cache, but not this worker's loaded lines.
    Translation::query()->where('item', 'text_octane_check')->update(['text' => 'Second']);
    cache()->flush();
    nextRequest();

    expect(__($key))->toBe('Second');
});

it('does not share the Pagic environment with every view', function(): void {
    // A shared value outlives the request: it would keep the previous request's controller in memory.
    resolve('pagic');

    expect(View::getShared())->not->toHaveKey('___env');
});

it('loads the notification manager when an octane worker starts', function(): void {
    config(['octane.warm' => ['auth', 'cache']]);

    (new SystemServiceProvider(app()))->boot();
    (new SystemServiceProvider(app()))->boot();

    expect(config('octane.warm'))->toBe(['auth', 'cache', ChannelManager::class]);
});

it('leaves the config alone when octane is not installed', function(): void {
    expect(config()->has('octane'))->toBeFalse()
        ->and(app()->resolved(ChannelManager::class))->toBeFalse();
});

it('adds no listener per request when the notification manager is loaded once', function(): void {
    $notification = new class extends Notification
    {
        public function via(): array
        {
            return [];
        }
    };
    $sendInNewRequest = function() use ($notification): int {
        // Octane handles each request in a clone of the application the worker booted.
        $sandbox = clone app();
        $sandbox->make(ChannelManager::class)->send(new AnonymousNotifiable, $notification);

        return count(Event::getRawListeners()[NotificationFailed::class] ?? []);
    };

    $before = $sendInNewRequest();
    expect($sendInNewRequest())->toBe($before + 1);

    app()->make(ChannelManager::class);
    $loaded = $sendInNewRequest();

    expect($sendInNewRequest())->toBe($loaded)
        ->and($sendInNewRequest())->toBe($loaded);
});

it('keeps what was registered at boot when a long-running worker clears the facades', function(): void {
    $igniter = Igniter::getFacadeRoot();
    $migrationPaths = Igniter::migrationPath();
    $controllerPaths = Igniter::controllerPath();
    $prunableModels = Igniter::prunableModels();
    Igniter::useMailerConfigFile();

    expect($migrationPaths)->not->toBeEmpty()
        ->and($controllerPaths)->not->toBeEmpty()
        ->and($prunableModels)->not->toBeEmpty();

    nextRequest();

    expect(Igniter::getFacadeRoot())->toBe($igniter)
        ->and(Igniter::migrationPath())->toBe($migrationPaths)
        ->and(Igniter::controllerPath())->toBe($controllerPaths)
        ->and(Igniter::prunableModels())->toBe($prunableModels)
        ->and(Igniter::usingMailerConfigFile())->toBeTrue();
});

it('forgets what was kept on the request before a queue worker starts the next job', function(): void {
    request()->attributes->set('octane.check', 'from the previous job');

    Event::dispatch(new JobProcessing('database', mock(Job::class, ['payload' => []])));

    expect(request()->attributes->all())->toBe([]);
});

it('keeps what is on the request when a sync job runs inside it', function(): void {
    request()->attributes->set('octane.check', 'from this request');

    dispatch_sync(fn(): null => null);
    Event::dispatch(new JobProcessing('sync', new SyncJob(app(), '{}', 'sync', 'sync')));

    expect(request()->attributes->get('octane.check'))->toBe('from this request');
});

it('sets the timezone from the settings before a queue worker starts the next job', function(): void {
    $timezone = date_default_timezone_get();
    $startNextJob = function(): void {
        app()->forgetScopedInstances();
        Event::dispatch(new JobProcessing('database', mock(Job::class, ['payload' => []])));
    };

    try {
        changeSettingElsewhere('timezone', 'Europe/Paris');
        $startNextJob();
        expect(date_default_timezone_get())->toBe('Europe/Paris');

        // Neither an earlier job's timezone nor an old setting carries into the next job.
        date_default_timezone_set('Asia/Tokyo');
        changeSettingElsewhere('timezone', 'America/New_York');
        $startNextJob();
        expect(date_default_timezone_get())->toBe('America/New_York');

        // A sync job leaves the timezone of the request or job it runs in alone.
        date_default_timezone_set('Asia/Tokyo');
        dispatch_sync(fn(): null => null);
        expect(date_default_timezone_get())->toBe('Asia/Tokyo');
    } finally {
        date_default_timezone_set($timezone);
    }
});

it('picks up translations and languages edited elsewhere before a queue worker starts the next job', function(): void {
    $startNextJob = function(string $job = Job::class): void {
        app()->forgetScopedInstances();
        Event::dispatch(new JobProcessing('database', mock($job, ['payload' => []])));
    };
    $key = 'igniter::default.text_worker_check';
    Translation::create([
        'locale' => 'en', 'namespace' => 'igniter', 'group' => 'default', 'item' => 'text_worker_check', 'text' => 'First',
    ]);
    $startNextJob();
    expect(__($key))->toBe('First')
        ->and(Language::findByCode('xx'))->toBeNull()
        ->and(Language::listSupported())->not->toHaveKey('xx');
    $activeName = Language::getActiveLocale()->name;

    // An admin saves the changes in a web request: that clears the shared cache, but nothing in this worker.
    Translation::query()->where('item', 'text_worker_check')->update(['text' => 'Second']);
    cache()->flush();
    Language::query()->insert(['code' => 'xx', 'name' => 'Added', 'idiom' => 'xx', 'status' => 1, 'is_default' => 0]);
    Language::query()->where('code', 'en')->update(['name' => 'Renamed']);

    // A sync job leaves what the request or job it runs in has loaded alone.
    $startNextJob(SyncJob::class);
    expect(__($key))->toBe('First')
        ->and(Language::getActiveLocale()->name)->toBe($activeName);

    $startNextJob();
    expect(__($key))->toBe('Second')
        ->and(Language::findByCode('xx')?->name)->toBe('Added')
        ->and(Language::listSupported())->toHaveKey('xx')
        ->and(Language::getActiveLocale()->name)->toBe('Renamed');
});

it('turns foreign key checks back on when a request that ran migrations ends', function(): void {
    $checks = fn(): int => (int)DB::selectOne('select @@foreign_key_checks as checks')->checks;
    DB::statement('SET FOREIGN_KEY_CHECKS=1');

    // One event for each group of migrations. A failed migration sends no event when it ends.
    Event::dispatch(new MigrationsStarted('up'));
    Event::dispatch(new MigrationsStarted('up'));
    expect($checks())->toBe(0);

    DB::enableQueryLog();
    app()->terminate();
    $enabled = collect(DB::getQueryLog())->pluck('query')->filter(fn(string $query): bool => str_contains(strtoupper($query), 'FOREIGN_KEY_CHECKS=1'));

    expect($checks())->toBe(1)
        ->and($enabled)->toHaveCount(1);
});

it('leaves foreign key checks alone when a request ran no migrations', function(): void {
    DB::enableQueryLog();
    app()->terminate();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn(string $query): bool => str_contains(strtoupper($query), 'FOREIGN_KEY_CHECKS')))->toBeEmpty();
});
