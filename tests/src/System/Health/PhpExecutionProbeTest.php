<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Closure;
use Igniter\Flame\Support\Facades\File;
use Igniter\System\Health\PhpExecutionProbe;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

function respondWithProbeToken(string $probePath): Closure
{
    return function() use ($probePath) {
        preg_match("/echo '([^']+)'/", (string) file_get_contents($probePath), $matches);

        return Http::response($matches[1]."\n", 200);
    };
}

beforeEach(function(): void {
    config(['app.url' => 'https://example.com']);
});

it('returns unverified when app url is missing', function(): void {
    config(['app.url' => '']);

    expect((new PhpExecutionProbe)->run('media', 'storage/media')['status'])->toBe('unverified');
});

it('returns secured when probe is not executed', function(): void {
    Http::fake(['*' => Http::response('', 404)]);

    $result = (new PhpExecutionProbe)->run('', 'storage');

    expect($result['status'])->toBe('secured')
        ->and(file_exists(storage_path('app/public/'.PhpExecutionProbe::PROBE_FILENAME)))->toBeFalse();
    Http::assertSent(fn($request): bool => $request->url() === 'https://example.com/storage/'.PhpExecutionProbe::PROBE_FILENAME);
});

it('returns secured when probe source is returned unexecuted', function(): void {
    Http::fake(['*' => Http::response("<?php echo 'token';", 200)]);

    expect((new PhpExecutionProbe)->run('media', 'storage/media')['status'])->toBe('secured');
});

it('returns vulnerable when probe is executed', function(): void {
    $directory = 'health-probe-test-'.uniqid();
    Http::fake(['*' => respondWithProbeToken(storage_path('app/public/'.$directory.'/'.PhpExecutionProbe::PROBE_FILENAME))]);

    $result = (new PhpExecutionProbe)->run($directory, 'storage/'.$directory);

    File::deleteDirectory(storage_path('app/public/'.$directory));

    expect($result['status'])->toBe('vulnerable');
});

it('returns unverified when directory cannot be created', function(): void {
    File::partialMock()->shouldReceive('isDirectory')->andReturnFalse();
    File::partialMock()->shouldReceive('makeDirectory')->andReturnFalse();

    expect((new PhpExecutionProbe)->run('media', 'storage/media')['status'])->toBe('unverified');
});

it('returns unverified when probe file cannot be written', function(): void {
    File::partialMock()->shouldReceive('put')->andReturnFalse();
    Http::fake();

    expect((new PhpExecutionProbe)->run('media', 'storage/media')['status'])->toBe('unverified');
    Http::assertNothingSent();
});

it('returns unverified when probe request fails', function(): void {
    Http::fake(fn() => throw new ConnectionException('Connection failed'));

    expect((new PhpExecutionProbe)->run('media', 'storage/media')['status'])->toBe('unverified');
});
