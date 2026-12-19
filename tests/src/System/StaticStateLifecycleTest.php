<?php

declare(strict_types=1);

namespace Igniter\Tests\System;

use Igniter\Admin\Classes\Navigation;
use Igniter\Admin\Classes\OnboardingSteps;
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
use Igniter\Main\Template\Page;
use Igniter\System\Actions\ModelAction;
use Igniter\System\Classes\ControllerAction;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Models\RequestLog;
use Igniter\System\Models\Settings;
use Igniter\System\ServiceProvider as SystemServiceProvider;
use Illuminate\Support\Facades\Event;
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
    ];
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
