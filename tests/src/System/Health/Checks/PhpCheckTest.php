<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Facades\Igniter\System\Helpers\SystemHelper;
use Igniter\Flame\Support\RequestCache;
use Igniter\System\Health\Checks\PhpCheck;
use Igniter\System\Health\Result;
use Illuminate\Http\Request;
use Mockery;

function setPhpCheckCliData(?array $data): void
{
    is_null($data)
        ? RequestCache::instance()->forget(PhpCheck::CLI_DATA_CACHE_KEY)
        : RequestCache::instance()->put(PhpCheck::CLI_DATA_CACHE_KEY, $data);
}

function makePhpCheck(array $ini = [], array $extensions = ['json']): PhpCheck
{
    $check = Mockery::mock(PhpCheck::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $check->shouldReceive('requiredExtensions')->andReturn($extensions);
    $check->shouldReceive('iniIsEnabled')->andReturnUsing(fn(string $key): bool => $ini[$key] ?? false);

    return $check;
}

beforeEach(function(): void {
    setPhpCheckCliData(['version' => '8.3.0', 'ini' => ['memory_limit' => '512M']]);
    SystemHelper::shouldReceive('phpIniValueInBytes')->with('memory_limit')->andReturn(512 * 1024 * 1024)->byDefault();
    SystemHelper::shouldReceive('phpSizeInBytes')->with('512M')->andReturn(512 * 1024 * 1024)->byDefault();
});

afterEach(function(): void {
    setPhpCheckCliData(null);
});

it('returns check details', function(): void {
    $check = new PhpCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.php'))
        ->and($check->icon())->toBe('fa fa-code')
        ->and($check->sortOrder())->toBe(20);
});

it('returns ok when php is configured correctly', function(): void {
    $result = makePhpCheck()->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.php_ok'))
        ->and($result->meta[lang('igniter::system.system.checks.php_cli')])->toBe('8.3.0')
        ->and($result->meta[lang('igniter::system.system.checks.memory_web')])->toBe('512 MB')
        ->and($result->meta[lang('igniter::system.system.checks.memory_cli')])->toBe('512 MB')
        ->and($result->meta[lang('igniter::system.system.checks.expose_php')])->toBe(lang('igniter::system.system.checks.disabled'))
        ->and($result->meta[lang('igniter::system.system.checks.missing')])->toBe(lang('igniter::system.system.checks.none'));
});

it('reports unlimited web memory', function(): void {
    SystemHelper::shouldReceive('phpIniValueInBytes')->with('memory_limit')->andReturn(-1);

    $result = makePhpCheck()->run();

    expect($result->meta[lang('igniter::system.system.checks.memory_web')])
        ->toBe(lang('igniter::system.system.checks.unlimited'));
});

it('fails when required extensions are missing', function(): void {
    $result = makePhpCheck(extensions: ['json', 'igniter_missing_extension'])->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.php_extensions_failed'))
        ->and($result->issues[0]['action'])->toBe(lang('igniter::system.system.checks.php_extensions_action', [
            'extensions' => 'igniter_missing_extension',
        ]))
        ->and($result->meta[lang('igniter::system.system.checks.missing')])->toBe([
            'value' => 'igniter_missing_extension',
            'status' => Result::STATUS_FAILED,
        ]);
});

it('warns when php cli is unavailable', function(): void {
    setPhpCheckCliData(['version' => null, 'ini' => []]);

    $result = makePhpCheck()->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.php_cli_unavailable'))
        ->and($result->meta[lang('igniter::system.system.checks.php_cli')])->toBe([
            'value' => lang('igniter::system.system.checks.unavailable'),
            'status' => Result::STATUS_WARNING,
        ])
        ->and($result->meta[lang('igniter::system.system.checks.memory_cli')])->toBe(lang('igniter::system.system.checks.unavailable'));
});

it('warns when memory limit is low', function(): void {
    setPhpCheckCliData(['version' => '8.3.0', 'ini' => ['memory_limit' => '128M']]);
    SystemHelper::shouldReceive('phpSizeInBytes')->with('128M')->andReturn(128 * 1024 * 1024);
    SystemHelper::shouldReceive('phpIniValueInBytes')->with('memory_limit')->andReturn(128 * 1024 * 1024);

    $result = makePhpCheck()->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.php_memory_low'))
        ->and($result->issues[0]['actionUrl'])->toBe('https://tastyigniter.com/support/articles/php-ini')
        ->and($result->meta[lang('igniter::system.system.checks.memory_web')]['status'])->toBe(Result::STATUS_WARNING)
        ->and($result->meta[lang('igniter::system.system.checks.memory_cli')]['status'])->toBe(Result::STATUS_WARNING);
});

it('warns about insecure ini settings outside production', function(): void {
    $result = makePhpCheck([
        'expose_php' => true,
        'display_errors' => true,
    ])->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->issues)->toHaveCount(2)
        ->and($result->issues[0]['summary'])->toBe(lang('igniter::system.system.checks.expose_php_enabled'))
        ->and($result->issues[1]['summary'])->toBe(lang('igniter::system.system.checks.display_errors_enabled'))
        ->and($result->meta[lang('igniter::system.system.checks.expose_php')])->toBe([
            'value' => lang('igniter::system.system.checks.enabled'),
            'status' => Result::STATUS_WARNING,
        ])
        ->and($result->meta[lang('igniter::system.system.checks.display_errors')]['status'])->toBe(Result::STATUS_WARNING);
});

it('fails about insecure ini settings in production', function(): void {
    $originalEnv = app()['env'];
    app()['env'] = 'production';

    try {
        $result = makePhpCheck([
            'expose_php' => true,
            'display_errors' => true,
            'allow_url_include' => true,
        ])->run();
    } finally {
        app()['env'] = $originalEnv;
    }

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.allow_url_include_enabled'))
        ->and($result->issues)->toHaveCount(3)
        ->and(collect($result->issues)->pluck('status')->unique()->all())->toBe([Result::STATUS_FAILED])
        ->and($result->meta[lang('igniter::system.system.checks.allow_url_include')]['status'])->toBe(Result::STATUS_FAILED)
        ->and($result->meta[lang('igniter::system.system.checks.expose_php')]['status'])->toBe(Result::STATUS_FAILED)
        ->and($result->meta[lang('igniter::system.system.checks.display_errors')]['status'])->toBe(Result::STATUS_FAILED);
});

it('reads php cli data from the cli binary and caches it', function(): void {
    setPhpCheckCliData(null);
    SystemHelper::shouldReceive('phpSizeInBytes')->andReturn(512 * 1024 * 1024);

    $check = new PhpCheck;
    $result = $check->run();
    $cliData = RequestCache::instance()->get(PhpCheck::CLI_DATA_CACHE_KEY);

    expect($result)->toBeInstanceOf(Result::class)
        ->and($cliData['version'])->toBe(PHP_VERSION)
        ->and($cliData['ini'])->toHaveKey('memory_limit')
        ->and($result->meta[lang('igniter::system.system.checks.php_cli')])->toBe(PHP_VERSION);
});

it('returns empty cli data when the cli binary fails', function(): void {
    setPhpCheckCliData(null);
    $originalPath = getenv('PATH');
    $originalServerPath = $_SERVER['PATH'] ?? null;
    $originalEnvPath = $_ENV['PATH'] ?? null;
    putenv('PATH=/igniter-nonexistent-path');
    $_SERVER['PATH'] = $_ENV['PATH'] = '/igniter-nonexistent-path';

    try {
        $result = makePhpCheck()->run();
    } finally {
        putenv('PATH='.$originalPath);
        $originalServerPath === null ? $_SERVER['PATH'] = $originalPath : $_SERVER['PATH'] = $originalServerPath;
        if ($originalEnvPath === null) {
            unset($_ENV['PATH']);
        } else {
            $_ENV['PATH'] = $originalEnvPath;
        }
    }

    expect($result->shortSummary)->toBe(lang('igniter::system.system.checks.php_cli_unavailable'))
        ->and($result->meta[lang('igniter::system.system.checks.memory_cli')])->toBe(lang('igniter::system.system.checks.unavailable'));
});

it('reports the web server of the request, not of the worker process', function(): void {
    // Under Laravel Octane $_SERVER is the worker's: the request carries the web server.
    app()->instance('request', Request::create('/', server: ['SERVER_SOFTWARE' => 'FrankenPHP']));

    expect((fn() => $this->context()['server'])->call(makePhpCheck()))->toBe('FrankenPHP');
});
