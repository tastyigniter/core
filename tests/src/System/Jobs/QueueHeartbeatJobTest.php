<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Jobs;

use Igniter\System\Health\Checks\BackgroundTasksCheck;
use Igniter\System\Jobs\QueueHeartbeatJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

it('stores the queue heartbeat in cache', function(): void {
    Carbon::setTestNow('2026-01-01 10:00:00');

    (new QueueHeartbeatJob)->handle();

    expect(Cache::get(BackgroundTasksCheck::QUEUE_HEARTBEAT_KEY))->toBe('2026-01-01 10:00:00');

    Carbon::setTestNow();
});
