<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Igniter\System\Classes\WorkerReloader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;

it('restarts the queue workers once, when the request or command ends', function() {
    Artisan::swap($kernel = mock(Kernel::class));
    $calls = 0;
    $kernel->shouldReceive('call')->with('queue:restart')->andReturnUsing(function() use (&$calls): int {
        $calls++;

        return 0;
    });

    resolve(WorkerReloader::class)->requestReload();
    resolve(WorkerReloader::class)->requestReload();
    expect($calls)->toBe(0);

    app()->terminate();
    expect($calls)->toBe(1);
});

it('sends the signal queue workers look for', function() {
    Cache::forget('illuminate:queue:restart');

    resolve(WorkerReloader::class)->reload();

    expect(Cache::get('illuminate:queue:restart'))->not->toBeNull();
});

it('does not fail the request when the workers can not be restarted', function() {
    Artisan::swap($kernel = mock(Kernel::class));
    $kernel->shouldReceive('call')->once()->andThrow(new RuntimeException('Cache is down'));
    Exceptions::fake();

    resolve(WorkerReloader::class)->reload();

    Exceptions::assertReported(RuntimeException::class);
});
