<?php

declare(strict_types=1);

namespace Igniter\Tests\Main\Http\Controllers;

use Igniter\Admin\Facades\Template;
use Igniter\Main\Classes\Theme;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Http\Controllers\Themes;
use Igniter\Main\Models\Theme as ThemeModel;
use Igniter\System\Facades\Assets;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

it('loads themes index page', function() {
    actingAsSuperUser()
        ->get(route('igniter.main.themes'))
        ->assertStatus(200);
});

it('loads customise theme page', function() {
    ThemeModel::factory()->findOrCreateTestTheme();
    $theme = resolve(ThemeManager::class)->findTheme('tests-theme');
    $theme->locked = true;

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'edit/tests-theme']))
        ->assertStatus(200);
});

it('no longer serves the template source page', function() {
    ThemeModel::factory()->findOrCreateTestTheme();

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'source/tests-theme']))
        ->assertDontSee('templateeditor');
});

it('redirects when unable to delete an active theme', function() {
    ThemeModel::factory()->findOrCreateTestTheme(['status' => 1, 'is_default' => 1]);

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'delete/tests-theme']))
        ->assertRedirect(admin_url('themes'));
});

it('deletes and redirect when theme exists in database and not filesystem', function() {
    app()->instance(ThemeManager::class, $themeManager = mock(ThemeManager::class));
    $themeManager->shouldReceive('findTheme')->andReturnNull();
    ThemeModel::create(['code' => 'no-theme', 'name' => 'Tests Theme']);

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'delete/no-theme']))
        ->assertRedirect(admin_url('themes'));
});

it('loads delete theme page', function() {
    ThemeModel::factory()->findOrCreateTestTheme();

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'delete/tests-theme']))
        ->assertStatus(200);
});

it('sets default theme correctly', function() {
    ThemeModel::factory()->findOrCreateTestTheme(['status' => 1]);

    actingAsSuperUser()
        ->post(route('igniter.main.themes'), ['code' => 'tests-theme'], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSetDefault',
        ])
        ->assertSee('X_IGNITER_REDIRECT');

    expect(ThemeModel::where('is_default', 1)->first()->code)->toBe('tests-theme');
});

it('resets theme customisation settings', function() {
    config(['igniter-system.buildThemeAssetsBundle' => true]);
    ThemeModel::factory()->findOrCreateTestTheme(['data' => ['field1' => 'value1']]);
    Assets::partialMock()->shouldReceive('buildBundles')->once();

    actingAsSuperUser()
        ->post(route('igniter.main.themes', ['slug' => 'edit/tests-theme']), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onReset',
        ])
        ->assertSee('X_IGNITER_REDIRECT');

    expect(ThemeModel::where('code', 'tests-theme')->first()->data)->toBe([]);
});

it('hides the child theme button when the theme disables child themes', function() {
    ThemeModel::factory()->findOrCreateTestTheme();
    $theme = resolve(ThemeManager::class)->findTheme('tests-theme');
    $theme->locked = true;
    $theme->child = false;

    actingAsSuperUser()
        ->get(route('igniter.main.themes', ['slug' => 'edit/tests-theme']))
        ->assertOk()
        ->assertDontSee('onCreateChild');
});

it('refuses to create a child theme when the theme disables it', function() {
    ThemeModel::factory()->findOrCreateTestTheme(['status' => 1]);
    resolve(ThemeManager::class)->findTheme('tests-theme')->child = false;

    actingAsSuperUser()
        ->post(route('igniter.main.themes', ['slug' => 'edit/tests-theme']), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onCreateChild',
        ])
        ->assertSee(lang('igniter::system.themes.alert_child_disabled'));
});

it('creates child theme', function() {
    ThemeModel::factory()->findOrCreateTestTheme(['status' => 1]);
    $childTheme = ThemeModel::create(['code' => 'child-theme', 'name' => 'Child Theme', 'status' => 1]);
    app()->instance(ThemeManager::class, $themeManager = mock(ThemeManager::class));
    $themeManager->shouldReceive('createChildTheme')->andReturn($childTheme);
    $themeManager->shouldReceive('paths')->andReturn(['child-theme' => testThemePath()]);
    $themeManager->shouldReceive('findTheme')->andReturn(new Theme(__DIR__));

    actingAsSuperUser()
        ->post(route('igniter.main.themes', ['slug' => 'edit/tests-theme']), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onCreateChild',
        ])
        ->assertSee('X_IGNITER_REDIRECT');

    expect(ThemeModel::where('is_default', 1)->first()->code)->toBe('child-theme');
});

it('redirects when deleting an active theme', function() {
    ThemeModel::factory()->findOrCreateTestTheme(['status' => 1, 'is_default' => 1]);

    actingAsSuperUser()
        ->post(route('igniter.main.themes', ['slug' => 'delete/tests-theme']), ['delete_data' => 1], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ])
        ->assertSee('X_IGNITER_REDIRECT');
});

it('deletes theme correctly', function() {
    app()->instance(ThemeManager::class, $themeManager = mock(ThemeManager::class));
    $themeManager->shouldReceive('deleteTheme')->once();
    ThemeModel::factory()->findOrCreateTestTheme();

    actingAsSuperUser()
        ->post(route('igniter.main.themes', ['slug' => 'delete/tests-theme']), ['delete_data' => 1], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ])
        ->assertSee('X_IGNITER_REDIRECT');
});

it('lists themes without inlining their screenshots', function() {
    actingAsSuperUser()
        ->get(route('igniter.main.themes'))
        ->assertOk()
        ->assertDontSee('data:image/png;base64', false);
});

it('serves a theme screenshot for the themes list', function() {
    $path = sys_get_temp_dir().'/screenshot-theme-'.uniqid();
    mkdir($path);
    file_put_contents($path.'/screenshot.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    resolve(ThemeManager::class)->themes['screenshot-theme'] = new Theme($path, ['code' => 'screenshot-theme']);

    $response = actingAsSuperUser()->get(admin_url('themes/screenshot/screenshot-theme'));

    expect($response->baseResponse)->toBeInstanceOf(BinaryFileResponse::class)
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=604800')
        ->and((new ThemeModel(['code' => 'screenshot-theme']))->screenshot_url)->toContain('themes/screenshot/screenshot-theme?v=')
        ->and((new ThemeModel(['code' => 'tests-theme']))->screenshot_url)->toBeNull();

    unlink($path.'/screenshot.png');
    rmdir($path);
});

it('returns not found for a theme screenshot that does not exist', function() {
    actingAsSuperUser()->get(admin_url('themes/screenshot/missing-theme'))->assertNotFound();
});

it('does not offer the page builder button for a theme without buildable pages', function() {
    app()->instance(ThemeManager::class, $themeManager = mock(ThemeManager::class));
    $themeManager->shouldReceive('findTheme')->with('missing-theme')->andReturnNull();
    Template::shouldReceive('setButton')->never();

    $controller = resolve(Themes::class);
    (new ReflectionMethod($controller, 'offerPageBuilderButton'))->invoke($controller, 'missing-theme');
});
