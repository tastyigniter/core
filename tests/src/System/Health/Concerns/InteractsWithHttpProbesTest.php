<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Concerns;

use Igniter\System\Health\Concerns\InteractsWithHttpProbes;
use Igniter\System\Health\Result;
use Illuminate\Http\Client\PendingRequest;

function makeHttpProbesHelper(): object
{
    return new class
    {
        use InteractsWithHttpProbes {
            baseUrl as public;
            httpClient as public;
            secured as public;
            vulnerable as public;
            unverified as public;
            probeResultStatus as public;
            responseBlocksAccess as public;
            bodyContainsAny as public;
        }
    };
}

it('returns base url without trailing slash or null when missing', function(): void {
    $helper = makeHttpProbesHelper();

    config(['app.url' => 'https://example.com/']);
    expect($helper->baseUrl())->toBe('https://example.com');

    config(['app.url' => '']);
    expect($helper->baseUrl())->toBeNull();
});

it('returns verifying http client outside local and testing environments', function(): void {
    $helper = makeHttpProbesHelper();

    expect($helper->httpClient())->toBeInstanceOf(PendingRequest::class);

    app()->detectEnvironment(fn(): string => 'production');

    expect($helper->httpClient())->toBeInstanceOf(PendingRequest::class);

    app()->detectEnvironment(fn(): string => 'testing');
});

it('builds probe statuses', function(): void {
    $helper = makeHttpProbesHelper();

    expect($helper->secured('a'))->toBe(['status' => 'secured', 'summary' => 'a'])
        ->and($helper->vulnerable('b'))->toBe(['status' => 'vulnerable', 'summary' => 'b'])
        ->and($helper->unverified('c'))->toBe(['status' => 'unverified', 'summary' => 'c'])
        ->and($helper->probeResultStatus('vulnerable'))->toBe(Result::STATUS_FAILED)
        ->and($helper->probeResultStatus('unverified'))->toBe(Result::STATUS_WARNING)
        ->and($helper->probeResultStatus('secured'))->toBeNull();
});

it('checks blocked responses and body markers', function(): void {
    $helper = makeHttpProbesHelper();

    expect($helper->responseBlocksAccess(403))->toBeTrue()
        ->and($helper->responseBlocksAccess(200))->toBeFalse()
        ->and($helper->bodyContainsAny('APP_KEY=secret', ['DB_PASSWORD=', 'APP_KEY=']))->toBeTrue()
        ->and($helper->bodyContainsAny('nothing here', ['APP_KEY=']))->toBeFalse();
});
