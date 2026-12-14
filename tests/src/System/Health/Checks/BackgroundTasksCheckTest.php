<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Igniter\System\Health\Checks\BackgroundTasksCheck;
use Igniter\System\Health\Result;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function(): void {
    Carbon::setTestNow('2026-01-01 12:00:00');
    Cache::forget(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY);
    Cache::forget(BackgroundTasksCheck::QUEUE_HEARTBEAT_KEY);
});

afterEach(function(): void {
    Carbon::setTestNow();
});

it('returns check details', function(): void {
    $check = new BackgroundTasksCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.background_tasks'))
        ->and($check->icon())->toBe('fa fa-clock')
        ->and($check->sortOrder())->toBe(60);
});

it('fails when the scheduler has never run', function(): void {
    config(['queue.default' => 'sync']);

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.schedule_failed'))
        ->and($result->meta[lang('igniter::system.system.checks.queue_last_run')])
        ->toBe(lang('igniter::system.system.checks.not_applicable'));
});

it('returns ok when the scheduler heartbeat is fresh and queue is sync', function(): void {
    config(['queue.default' => 'sync']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->subMinute()->toDateTimeString());

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.background_tasks_ok'))
        ->and($result->meta[lang('igniter::system.system.checks.schedule_last_run')])->toBe('2026-01-01 11:59:00');
});

it('fails when the scheduler heartbeat is stale', function(): void {
    config(['queue.default' => 'sync']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->subMinutes(10)->toDateTimeString());

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.schedule_stale', ['minutes' => 10]))
        ->and($result->issues[0]['actionUrl'])->toContain('setting-up-the-task-scheduler')
        ->and($result->meta[lang('igniter::system.system.checks.schedule_last_run')]['status'])->toBe(Result::STATUS_FAILED);
});

it('warns when the queue worker has never run', function(): void {
    config(['queue.default' => 'database']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->toDateTimeString());

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.queue_worker_not_detected'))
        ->and($result->issues[0]['actionUrl'])->toContain('setting-up-the-queue-daemon')
        ->and($result->meta[lang('igniter::system.system.checks.queue_last_run')])->toBe([
            'value' => lang('igniter::system.system.checks.never'),
            'status' => Result::STATUS_WARNING,
        ]);
});

it('warns when the queue worker heartbeat is stale', function(): void {
    config(['queue.default' => 'database']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->toDateTimeString());
    Cache::put(BackgroundTasksCheck::QUEUE_HEARTBEAT_KEY, now()->subMinutes(30)->toDateTimeString());

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.queue_worker_stale', ['minutes' => 30]))
        ->and($result->meta[lang('igniter::system.system.checks.queue_last_run')])->toBe([
            'value' => '2026-01-01 11:30:00',
            'status' => Result::STATUS_WARNING,
        ]);
});

it('returns ok when the queue worker heartbeat is fresh', function(): void {
    config(['queue.default' => 'database']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->toDateTimeString());
    Cache::put(BackgroundTasksCheck::QUEUE_HEARTBEAT_KEY, now()->subMinute()->toDateTimeString());

    $result = (new BackgroundTasksCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->meta[lang('igniter::system.system.checks.queue_last_run')])->toBe('2026-01-01 11:59:00');
});

it('warns when there are failed jobs', function(): void {
    config(['queue.default' => 'database']);
    Cache::put(BackgroundTasksCheck::SCHEDULE_HEARTBEAT_KEY, now()->toDateTimeString());
    Cache::put(BackgroundTasksCheck::QUEUE_HEARTBEAT_KEY, now()->toDateTimeString());

    $createdTable = false;
    if (!Schema::hasTable('failed_jobs')) {
        Schema::create('failed_jobs', function($table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
        $createdTable = true;
    }

    try {
        DB::table('failed_jobs')->insert([
            'uuid' => 'health-check-failed-job',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Exception',
        ]);

        $result = (new BackgroundTasksCheck)->run();
    } finally {
        DB::table('failed_jobs')->where('uuid', 'health-check-failed-job')->delete();
        if ($createdTable) {
            Schema::dropIfExists('failed_jobs');
        }
    }

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.queue_worker_failed_jobs', ['count' => 1]))
        ->and($result->meta[lang('igniter::system.system.checks.failed_jobs')])->toBe([
            'value' => '1',
            'status' => Result::STATUS_WARNING,
        ]);
});
