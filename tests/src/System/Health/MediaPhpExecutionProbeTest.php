<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Igniter\Flame\Support\Facades\File;
use Igniter\System\Health\MediaPhpExecutionProbe;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function(): void {
    config(['app.url' => 'https://example.com/']);
});

it('returns unverified when app url is missing', function(): void {
    config(['app.url' => '']);

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('unverified');
});

it('returns secured when media probe is not executed', function(): void {
    Http::fake(['*' => Http::response('', 404)]);

    $result = (new MediaPhpExecutionProbe)->run();

    expect($result['status'])->toBe('secured')
        ->and(file_exists(storage_path('app/public/media/'.MediaPhpExecutionProbe::PROBE_FILENAME)))->toBeFalse();
    Http::assertSent(fn($request): bool => $request->url() === 'https://example.com/storage/media/'.MediaPhpExecutionProbe::PROBE_FILENAME);
});

it('returns vulnerable when media probe is executed', function(): void {
    $probePath = storage_path('app/public/media/'.MediaPhpExecutionProbe::PROBE_FILENAME);
    Http::fake(['*' => function() use ($probePath) {
        preg_match("/echo '([^']+)'/", (string) file_get_contents($probePath), $matches);

        return Http::response($matches[1], 200);
    }]);

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('vulnerable');
});

it('creates media directory when missing', function(): void {
    File::partialMock()->shouldReceive('isDirectory')->andReturnFalse();
    File::partialMock()->shouldReceive('makeDirectory')->andReturnTrue();
    Http::fake(['*' => Http::response('', 404)]);

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('secured');
});

it('returns unverified when media directory cannot be created', function(): void {
    File::partialMock()->shouldReceive('isDirectory')->andReturnFalse();
    File::partialMock()->shouldReceive('makeDirectory')->andReturnFalse();

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('unverified');
});

it('returns unverified when media probe file cannot be written', function(): void {
    File::partialMock()->shouldReceive('put')->andReturnFalse();

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('unverified');
});

it('returns unverified when media probe request fails', function(): void {
    Http::fake(fn() => throw new ConnectionException('Connection failed'));

    expect((new MediaPhpExecutionProbe)->run()['status'])->toBe('unverified');
});

it('uses verifying http client outside local and testing environments', function(): void {
    $probe = new class extends MediaPhpExecutionProbe
    {
        public function client()
        {
            return $this->httpClient();
        }
    };

    app()->detectEnvironment(fn(): string => 'production');
    $client = $probe->client();
    app()->detectEnvironment(fn(): string => 'testing');

    expect($client)->toBeInstanceOf(PendingRequest::class);
});
