<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Igniter\Flame\Support\Facades\Igniter;
use Igniter\System\Classes\MailManager;
use Igniter\System\Health\Checks\ApplicationCheck;
use Igniter\System\Health\Result;
use Igniter\System\Models\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('returns check details', function(): void {
    $check = new ApplicationCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.application'))
        ->and($check->icon())->toBe('fa fa-tag')
        ->and($check->sortOrder())->toBe(10);
});

it('returns ok when debug is disabled and queue is not sync', function(): void {
    config(['app.debug' => false, 'queue.default' => 'database']);

    $result = (new ApplicationCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->issues)->toBe([])
        ->and($result->meta[lang('igniter::system.system.checks.debug_mode')])
        ->toBe(lang('igniter::system.system.checks.disabled'));
});

it('warns when debug mode is enabled outside production', function(): void {
    config(['app.debug' => true, 'queue.default' => 'database']);

    $result = (new ApplicationCheck)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.debug_mode_on'))
        ->and($result->meta[lang('igniter::system.system.checks.debug_mode')]['status'])->toBe(Result::STATUS_WARNING);
});

it('fails when debug mode is enabled in production', function(): void {
    config(['app.debug' => true, 'queue.default' => 'database']);
    $originalEnv = app()['env'];
    app()['env'] = 'production';

    try {
        $result = (new ApplicationCheck)->run();
    } finally {
        app()['env'] = $originalEnv;
    }

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.debug_mode_enabled'))
        ->and($result->meta[lang('igniter::system.system.checks.debug_mode')]['status'])->toBe(Result::STATUS_FAILED);
});

it('warns when queue driver is sync', function(): void {
    config(['app.debug' => false, 'queue.default' => 'sync']);

    $result = (new ApplicationCheck)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.queue_driver_sync'))
        ->and($result->issues[0]['actionUrl'])->toContain('setting-up-the-queue-daemon');
});

it('shows the mail driver from the admin mail settings before any mail is sent', function(): void {
    config(['mail.default' => 'array']);
    setting()->set('protocol', 'smtp');
    resolve(MailManager::class)->useAdminSettings();
    $label = lang('igniter::system.system.checks.mail_driver');

    expect((new ApplicationCheck)->run()->meta[$label])->toBe('smtp')
        ->and(config('mail.default'))->toBe('array');

    Igniter::useMailerConfigFile();

    expect((new ApplicationCheck)->run()->meta[$label])->toBe('array');
});

it('shows the mail driver from the config file until the admin mail settings are saved', function(): void {
    config(['mail.default' => 'array']);
    setting()->set('protocol', 'log');

    expect((new ApplicationCheck)->run()->meta[lang('igniter::system.system.checks.mail_driver')])->toBe('array');
});

it('fails when the database connection cannot be established', function(): void {
    // Load translations before switching to the broken connection, as they are read from the database.
    lang('igniter::system.system.checks.database_failed');
    // Settings are read from the database too, when they are not cached.
    app()->forgetScopedInstances();
    Settings::clearInternalCache();
    Cache::flush();
    $originalDefault = config('database.default');
    config([
        'app.debug' => false,
        'queue.default' => 'database',
        'database.connections.broken_health' => [
            'driver' => 'sqlite',
            'database' => '/nonexistent/health/check.sqlite',
            'prefix' => '',
        ],
    ]);
    DB::setDefaultConnection('broken_health');

    try {
        $result = (new ApplicationCheck)->run();
    } finally {
        DB::setDefaultConnection($originalDefault);
        DB::purge('broken_health');
    }

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.database_failed'))
        ->and($result->meta[lang('igniter::system.system.checks.database')])->toBe([
            'value' => lang('igniter::system.system.checks.database_failed'),
            'status' => Result::STATUS_FAILED,
        ]);
});
