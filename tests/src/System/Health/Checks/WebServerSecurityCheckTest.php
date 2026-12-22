<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Igniter\System\Health\Checks\WebServerSecurityCheck;
use Igniter\System\Health\Result;
use Igniter\System\Health\WebServerSecurityProbes;
use Illuminate\Http\Request;
use Mockery;

function mockWebServerSecurityProbes(array $probes): void
{
    $mock = Mockery::mock(WebServerSecurityProbes::class);
    $mock->shouldReceive('run')->andReturn($probes);
    app()->instance(WebServerSecurityProbes::class, $mock);
}

it('returns check details', function(): void {
    $check = new WebServerSecurityCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.web_server_security'))
        ->and($check->icon())->toBe('fa fa-shield-halved')
        ->and($check->sortOrder())->toBe(50);
});

it('returns ok when all probes are secured', function(): void {
    mockWebServerSecurityProbes([
        'media_php' => ['status' => 'secured', 'summary' => 'Media PHP blocked'],
        'https' => ['status' => 'secured', 'summary' => 'HTTPS enabled'],
    ]);

    $result = (new WebServerSecurityCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.web_server_security_ok'))
        ->and($result->meta[lang('igniter::system.system.checks.web_server_security_https')])->toBe('HTTPS enabled');
});

it('fails with docs link when a probe is vulnerable', function(): void {
    mockWebServerSecurityProbes([
        'env_exposure' => ['status' => 'vulnerable', 'summary' => 'Env file exposed'],
        'https' => ['status' => 'unverified', 'summary' => 'HTTPS unverified'],
        'custom_probe' => ['status' => 'secured', 'summary' => 'Custom secured'],
    ]);

    $result = (new WebServerSecurityCheck)->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe('Env file exposed')
        ->and($result->issues)->toHaveCount(2)
        ->and($result->issues[0]['actionUrl'])->toBe(WebServerSecurityCheck::DOCS_WEB_SERVER_CONFIG_URL)
        ->and($result->issues[0]['actionUrlLabel'])->toBe(lang('igniter::system.system.checks.view_docs'))
        ->and($result->issues[1]['status'])->toBe(Result::STATUS_WARNING)
        ->and($result->issues[1])->not->toHaveKey('actionUrl')
        ->and($result->meta[lang('igniter::system.system.checks.web_server_security_env')])->toBe([
            'value' => 'Env file exposed',
            'status' => Result::STATUS_FAILED,
        ])
        ->and($result->meta[lang('igniter::system.system.checks.web_server_security_https')])->toBe([
            'value' => 'HTTPS unverified',
            'status' => Result::STATUS_WARNING,
        ])
        ->and($result->meta['custom_probe'])->toBe('Custom secured');
});

it('reports the web server of the request, not of the worker process', function(): void {
    // Under Laravel Octane $_SERVER is the worker's: the request carries the web server.
    app()->instance('request', Request::create('/', server: ['SERVER_SOFTWARE' => 'FrankenPHP']));

    $meta = (fn() => $this->meta([]))->call(resolve(WebServerSecurityCheck::class));

    expect($meta[lang('igniter::system.system.checks.web_server')])->toBe('FrankenPHP');
});
