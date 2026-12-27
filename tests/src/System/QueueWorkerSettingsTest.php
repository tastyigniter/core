<?php

declare(strict_types=1);

namespace Igniter\Tests\System;

use Igniter\Flame\Pagic\Source\FileSource;
use Igniter\Flame\Pagic\Source\MemorySource;
use Igniter\Main\Template\Page;
use Igniter\System\Models\Settings;
use Igniter\Tests\System\Fixtures\TestExtensionSettingsModel;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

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

it('reads changed theme files before each queued job', function(string $jobClass, string $expected) {
    config(['igniter-pagic.parsedTemplateCacheTTL' => 60]);
    $path = sys_get_temp_dir().'/'.uniqid('queue-worker-theme-');
    File::ensureDirectoryExists($path.'/_pages');
    Page::getSourceResolver()->addSource('queue-worker-theme', new FileSource($path));
    $file = $path.'/_pages/queue-worker-page.blade.php';
    $write = function(string $title, int $time) use ($file): void {
        File::put($file, "---\ntitle: '{$title}'\npermalink: '/queue-worker-page'\n---\n<p>Page</p>\n");
        touch($file, $time);
    };
    $title = fn(): ?string => Page::loadCached('queue-worker-theme', 'queue-worker-page')?->title;

    try {
        $write('Old title', time() - 100);
        expect($title())->toBe('Old title');

        $write('New title', time() - 50);
        event(new JobProcessing('queue', mock($jobClass, ['payload' => []])));

        expect($title())->toBe($expected);
    } finally {
        File::deleteDirectory($path);
        MemorySource::$cache = [];
    }
})->with([
    'in a queue worker' => [Job::class, 'New title'],
    'inside a request' => [SyncJob::class, 'Old title'],
]);
