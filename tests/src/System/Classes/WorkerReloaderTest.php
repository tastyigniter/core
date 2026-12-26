<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Igniter\System\Classes\WorkerReloader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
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

it('reloads the Octane workers from a separate process', function() {
    Process::fake();
    config(['octane.server' => 'frankenphp']);

    resolve(WorkerReloader::class)->reload();

    Process::assertRan(fn(PendingProcess $process): bool => array_slice((array)$process->command, 1) === [base_path('artisan'), 'octane:reload', '--no-interaction']
        && $process->path === base_path()
        && $process->quietly
        && $process->options === ['create_new_console' => true]);
});

it('does not start a process when Octane is not installed', function() {
    Process::fake();
    config(['octane.server' => null]);

    resolve(WorkerReloader::class)->reload();

    Process::assertNothingRan();
});

it('does not fail the request when the Octane reload can not be started', function() {
    Process::shouldReceive('path')->once()->andThrow(new RuntimeException('Unable to start'));
    config(['octane.server' => 'frankenphp']);
    Exceptions::fake();

    resolve(WorkerReloader::class)->reload();

    Exceptions::assertReported(RuntimeException::class);
});
