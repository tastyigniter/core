<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Helpers;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\System\Helpers\SystemHelper;
use Illuminate\Http\Request;

class RoadRunnerClient {}

it('returns correct PHP version', function() {
    $version = (new SystemHelper)->phpVersion();

    expect($version)->toBe(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION);
});

it('returns correct extension version', function() {
    $version = (new SystemHelper)->extensionVersion('json');

    expect($version)->toBe(phpversion('json'));
});

it('normalizes version correctly', function() {
    $version = (new SystemHelper)->normalizeVersion('7.4.3-1+ubuntu18.04.1+deb.sury.org+1');

    expect($version)->toBe('7.4.3');
});

it('validates version correctly', function() {
    expect((new SystemHelper)->validateVersion('v1.2.3'))->toBeTrue()
        ->and((new SystemHelper)->validateVersion('1.2.3'))->toBeTrue()
        ->and((new SystemHelper)->validateVersion('1.2'))->toBeTrue()
        ->and((new SystemHelper)->validateVersion('1'))->toBeTrue()
        ->and((new SystemHelper)->validateVersion('1.2.3-alpha'))->toBeTrue()
        ->and((new SystemHelper)->validateVersion('invalid-version'))->toBeFalse();
});

it('asserts ini_set works', function() {
    $result = (new SystemHelper)->assertIniSet();

    expect($result)->toBeTrue();
});

it('asserts ini max execution time is less than 120', function() {
    $oldValue = ini_get('max_execution_time');
    ini_set('max_execution_time', 100);

    $result = (new SystemHelper)->assertIniMaxExecutionTime(120);

    expect($result)->toBeTrue();
    ini_set('max_execution_time', $oldValue);
});

it('asserts ini memory limit is less than 256MB', function() {
    expect((new SystemHelper)->assertIniMemoryLimit(250))->toBeBool();
});

it('retrieves PHP ini value as bool', function() {
    $oldValue = ini_get('display_errors');
    ini_set('display_errors', 1);

    $result = (new SystemHelper)->phpIniValueAsBool('display_errors');

    expect($result)->toBeTrue();
    ini_set('display_errors', $oldValue);
});

it('retrieves PHP ini value in bytes', function() {
    $result = (new SystemHelper)->phpIniValueInBytes('memory_limit');

    expect($result)->not()->toBeNull();
});

it('normalizes PHP size in bytes', function() {
    expect((new SystemHelper)->phpSizeInBytes('2G'))->toBe(2 * 1024 * 1024 * 1024)
        ->and((new SystemHelper)->phpSizeInBytes('2M'))->toBe(2 * 1024 * 1024)
        ->and((new SystemHelper)->phpSizeInBytes('2K'))->toBe(2 * 1024);
});

it('replaces value in env file', function() {
    File::shouldReceive('put')->once();
    File::shouldReceive('get')->andReturn('APP_ENV=local');

    (new SystemHelper)->replaceInEnv('APP_ENV', 'APP_ENV=production');
});

it('throws exception for unsupported extension config file', function() {
    File::shouldReceive('exists')->with('/path/extension.json')->andReturn(true);

    expect(fn() => (new SystemHelper)->extensionConfigFromFile('/path'))->toThrow(SystemException::class);
});

it('validates extension config correctly', function() {
    $config = [
        'code' => 'test.extension',
        'name' => 'Test Extension',
        'description' => 'This is a test extension',
    ];

    $result = (new SystemHelper)->extensionValidateConfig($config);

    expect($result)->toBe($config);
});

it('detects running on Windows', function() {
    $result = (new SystemHelper)->runningOnWindows();

    expect($result)->toBe(PHP_OS_FAMILY === 'Windows');
});

it('detects running on Mac', function() {
    $result = (new SystemHelper)->runningOnMac();

    expect($result)->toBe(PHP_OS_FAMILY === 'Darwin');
});

it('detects running on Linux', function() {
    $result = (new SystemHelper)->runningOnLinux();

    expect($result)->toBe(PHP_OS_FAMILY === 'Linux');
});

it('resolves installation url from app url', function(): void {
    config(['app.url' => 'https://example.com/']);

    expect((new SystemHelper)->resolveUrl())->toBe('https://example.com');
});

it('throws when app url is missing', function(): void {
    config(['app.url' => null]);

    expect(fn() => (new SystemHelper)->resolveUrl())
        ->toThrow(ApplicationException::class);
});

it('builds composer platform header lines', function(): void {
    config(['app.url' => 'https://example.com']);

    expect((new SystemHelper)->composerHeaderLines())
        ->toBe([
            'X-Igniter-Platform: php:'.PHP_VERSION.';version:'.Igniter::version().';url:https://example.com',
        ]);
});

it('replaces env values literally', function(string $value) {
    $basePath = sys_get_temp_dir().'/igniter-env-'.uniqid();
    mkdir($basePath);
    file_put_contents($basePath.'/.env', "APP_NAME=Old\nIGNITER_TEST_VALUE=old\nAPP_DEBUG=false\n");
    app()->setBasePath($basePath);

    (new SystemHelper)->replaceInEnv('IGNITER_TEST_VALUE=', 'IGNITER_TEST_VALUE='.$value);
    putenv('IGNITER_TEST_VALUE');

    expect(file_get_contents($basePath.'/.env'))->toBe("APP_NAME=Old\nIGNITER_TEST_VALUE={$value}\nAPP_DEBUG=false\n");
})->with([
    'backreference' => ['key$1'],
    'whole match reference' => ['key$0'],
    'escaped backreference' => ['key\\1'],
    'braced backreference' => ['key${1}'],
]);

it('treats the env search key literally', function() {
    $basePath = sys_get_temp_dir().'/igniter-env-'.uniqid();
    mkdir($basePath);
    file_put_contents($basePath.'/.env', "APP_KEY=one\nAPPXKEY=two\n");
    app()->setBasePath($basePath);

    (new SystemHelper)->replaceInEnv('APP.KEY=', 'APP.KEY=three');
    putenv('APP.KEY');

    expect(file_get_contents($basePath.'/.env'))->toBe("APP_KEY=one\nAPPXKEY=two\n");
});

it('refuses env values containing line breaks or null bytes', function(string $search, string $replace) {
    File::shouldReceive('put')->never();

    expect(fn() => (new SystemHelper)->replaceInEnv($search, $replace))
        ->toThrow(SystemException::class);
})->with([
    'newline in value' => ['IGNITER_CARTE_KEY=', "IGNITER_CARTE_KEY=key\nAPP_DEBUG=true"],
    'carriage return in value' => ['IGNITER_CARTE_KEY=', "IGNITER_CARTE_KEY=key\rAPP_DEBUG=true"],
    'null byte in value' => ['IGNITER_CARTE_KEY=', "IGNITER_CARTE_KEY=key\0"],
    'newline in search' => ["IGNITER_CARTE_KEY=\n", 'IGNITER_CARTE_KEY=key'],
]);

it('names the web server of the request', function(): void {
    app()->instance('request', Request::create('/', server: ['SERVER_SOFTWARE' => 'nginx/1.27']));

    expect((new SystemHelper)->webServerName())->toBe('nginx/1.27');
});

it('names the octane server when the request does not carry one', function(): void {
    app()->instance('request', Request::create('/'));

    expect((new SystemHelper)->webServerName())->toBeNull();

    // An Octane worker binds the client of the server it runs on.
    app()->instance('Laravel\Octane\Contracts\Client', new RoadRunnerClient);

    expect((new SystemHelper)->webServerName())->toBe('RoadRunner');
});
