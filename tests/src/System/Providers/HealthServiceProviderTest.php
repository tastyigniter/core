<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Providers;

use Igniter\System\Health\Checks\BackgroundTasksCheck;
use Igniter\System\Jobs\QueueHeartbeatJob;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function healthScheduledEvent(string $name): CallbackEvent
{
    $schedule = new Schedule;

    Event::dispatch('console.schedule', [$schedule]);

    return collect($schedule->events())->first(fn($event): bool => $event->description === $name);
}

it('schedules the schedule heartbeat', function(): void {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $event = healthScheduledEvent('system-schedule-heartbeat');

    $event->run(app());

    expect(Cache::get(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY))->toBe('2026-01-01 10:00:00');

    Carbon::setTestNow();
});

it('dispatches queue heartbeat when queue is not sync', function(): void {
    Queue::fake();
    config(['queue.default' => 'database']);

    healthScheduledEvent('system-queue-heartbeat')->run(app());

    Queue::assertPushed(QueueHeartbeatJob::class);
});

it('does not dispatch queue heartbeat when queue is sync', function(): void {
    Queue::fake();
    config(['queue.default' => 'sync']);

    healthScheduledEvent('system-queue-heartbeat')->run(app());

    Queue::assertNothingPushed();
});
