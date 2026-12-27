<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Igniter\System\Health\PhpExecutionProbe;
use Igniter\System\Health\WebServerSecurityProbes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

function fakePhpExecutionProbe(): void
{
    $probe = mock(PhpExecutionProbe::class);
    $probe->shouldReceive('run')->andReturn(['status' => 'secured', 'summary' => 'secured']);
    app()->instance(PhpExecutionProbe::class, $probe);
}

function fakeProbeResponses(array $responses, int $defaultStatus = 404): void
{
    Http::fake(function(Request $request) use ($responses, $defaultStatus) {
        foreach ($responses as $path => $response) {
            if (str_ends_with($request->url(), $path)) {
                return $response instanceof Throwable ? throw $response : $response;
            }
        }

        return Http::response('', $defaultStatus);
    });
}

beforeEach(function(): void {
    fakePhpExecutionProbe();
});

it('returns unverified for all url based probes when app url is missing', function(): void {
    config(['app.url' => '']);
    Http::fake();

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('unverified')
        ->and($results['sensitive_files']['status'])->toBe('unverified')
        ->and($results['directory_listing']['status'])->toBe('unverified')
        ->and($results['https']['status'])->toBe('unverified');

    Http::assertNothingSent();
});

it('stops probing once the site does not answer in time', function(): void {
    config(['app.url' => 'https://example.com']);
    $this->freezeTime();
    $requests = 0;
    Http::fake(function() use (&$requests): never {
        $requests++;
        $this->travel(5)->seconds();

        throw new ConnectionException('Operation timed out');
    });

    $results = (new WebServerSecurityProbes)->run();

    expect($requests)->toBe(1)
        ->and(array_column($results, 'status'))->toBe(['secured', 'secured', 'unverified', 'unverified', 'unverified', 'secured'])
        ->and(array_keys($results))->toBe(['media_php', 'storage_php', 'env_exposure', 'sensitive_files', 'directory_listing', 'https'])
        ->and($results['directory_listing']['summary'])->toBe($results['env_exposure']['summary']);
});

it('keeps probing when a request fails straight away', function(): void {
    config(['app.url' => 'https://example.com']);
    $this->freezeTime();
    fakeProbeResponses(['/.env' => new ConnectionException('Connection reset')]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('unverified')
        ->and($results['sensitive_files']['status'])->toBe('secured')
        ->and($results['directory_listing']['status'])->toBe('secured');
});

it('returns secured when everything is blocked over https', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses([]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['media_php']['status'])->toBe('secured')
        ->and($results['storage_php']['status'])->toBe('secured')
        ->and($results['env_exposure']['status'])->toBe('secured')
        ->and($results['sensitive_files']['status'])->toBe('secured')
        ->and($results['directory_listing']['status'])->toBe('secured')
        ->and($results['https']['status'])->toBe('secured');
});

it('detects exposed env file by markers', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses(['/.env' => Http::response('APP_KEY=base64:secret', 500)]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('vulnerable');
});

it('detects exposed env file by successful response', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses(['/../.env' => Http::response('something', 200)]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('vulnerable');
});

it('treats non successful responses without markers as secured', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses([], 500);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('secured')
        ->and($results['sensitive_files']['status'])->toBe('secured');
});

it('detects exposed sensitive files', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses(['/composer.json' => Http::response('{"name": "app"}', 200)]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['sensitive_files']['status'])->toBe('vulnerable');
});

it('detects directory listing', function(): void {
    config(['app.url' => 'https://example.com']);
    fakeProbeResponses(['/storage/media/' => Http::response('<title>Index of /storage/media</title>', 200)]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['directory_listing']['status'])->toBe('vulnerable');
});

it('returns unverified when probe requests fail', function(): void {
    config(['app.url' => 'https://example.com']);
    Http::fake(fn() => throw new ConnectionException('Connection failed'));

    $results = (new WebServerSecurityProbes)->run();

    expect($results['env_exposure']['status'])->toBe('unverified')
        ->and($results['sensitive_files']['status'])->toBe('unverified')
        ->and($results['directory_listing']['status'])->toBe('unverified');
});

it('returns unverified for http outside production', function(): void {
    config(['app.url' => 'http://example.com']);
    fakeProbeResponses([]);

    $results = (new WebServerSecurityProbes)->run();

    expect($results['https']['status'])->toBe('unverified');
});

it('returns vulnerable for http in production', function(): void {
    config(['app.url' => 'http://example.com']);
    fakeProbeResponses([]);
    app()->detectEnvironment(fn(): string => 'production');

    $results = (new WebServerSecurityProbes)->run();

    app()->detectEnvironment(fn(): string => 'testing');

    expect($results['https']['status'])->toBe('vulnerable');
});
