<?php

declare(strict_types=1);

namespace Igniter\Tests\System;

use Igniter\System\Models\Settings;
use Igniter\Tests\System\Fixtures\TestExtensionSettingsModel;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;

// Saves a setting the way another process does, without this process noticing
function changeSettingInAnotherProcess(string $value): void
{
    DB::table('settings')->updateOrInsert(['sort' => 'config', 'item' => 'worker_test'], ['value' => $value]);
}

it('reads changed settings before each queued job', function() {
    changeSettingInAnotherProcess('old');
    resolve(Settings::class)->resetFieldValues();
    expect(setting('worker_test'))->toBe('old');

    changeSettingInAnotherProcess('new');
    event(new JobProcessing('redis', mock(Job::class, ['payload' => []])));

    expect(setting('worker_test'))->toBe('new');
});

it('keeps the loaded settings when a job runs inside a request', function() {
    changeSettingInAnotherProcess('old');
    resolve(Settings::class)->resetFieldValues();
    expect(setting('worker_test'))->toBe('old');

    changeSettingInAnotherProcess('new');
    event(new JobProcessing('sync', mock(SyncJob::class, ['payload' => []])));

    expect(setting('worker_test'))->toBe('old');
});

it('reads changed extension settings before each queued job', function() {
    TestExtensionSettingsModel::set('name', 'old');
    expect(TestExtensionSettingsModel::get('name'))->toBe('old');

    DB::table('extension_settings')->where('item', (new TestExtensionSettingsModel)->settingsCode)
        ->update(['data' => json_encode(['name' => 'new'])]);
    event(new JobProcessing('redis', mock(Job::class, ['payload' => []])));

    expect(TestExtensionSettingsModel::get('name'))->toBe('new');
});
