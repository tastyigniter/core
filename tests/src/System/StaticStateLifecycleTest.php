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
use Igniter\Flame\Pagic\Model as PagicModel;
use Igniter\Flame\Pagic\PagicServiceProvider;
use Igniter\Flame\Support\Extendable;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Main\Classes\MainController;
use Igniter\Main\Template\Page;
use Igniter\System\Actions\ModelAction;
use Igniter\System\Classes\ControllerAction;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Models\Country;
use Igniter\System\Models\RequestLog;
use Igniter\System\Models\Settings;
use Igniter\System\ServiceProvider as SystemServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use ReflectionMethod;
use ReflectionProperty;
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
    } finally {
        date_default_timezone_set($timezone);
    }
});
