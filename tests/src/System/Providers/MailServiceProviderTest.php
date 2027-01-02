<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Providers;

use Igniter\Flame\Support\Facades\Igniter;
use Igniter\System\Classes\MailManager;
use Igniter\System\Models\Settings;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/**
 * Changes the mail settings the way another process would: straight in the database.
 */
function changeMailSettingsElsewhere(string $host, string $sender): void
{
    $settings = ['protocol' => 'smtp', 'smtp_host' => $host, 'smtp_port' => 2525, 'sender_name' => 'Sender', 'sender_email' => $sender];
    foreach ($settings as $item => $value) {
        Settings::query()->updateOrInsert(['sort' => 'config', 'item' => $item], ['value' => Settings::encodeValue($value)]);
    }
}

/**
 * What a queue worker does before it runs the next job.
 */
function startNextJob(string $job = Job::class): void
{
    app()->forgetScopedInstances();
    Event::dispatch(new JobProcessing('database', mock($job, ['payload' => []])));
}

function mailServer(): string
{
    return (string)Mail::mailer()->getSymfonyTransport();
}

beforeEach(function(): void {
    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstances();
    changeMailSettingsElsewhere('mail-one.test', 'one@example.com');
    app()->forgetScopedInstances();
    resolve(MailManager::class)->useAdminSettings();
});

it('uses the mail config file until the admin mail settings are saved', function(): void {
    Settings::query()->where(['sort' => 'prefs', 'item' => 'mail_settings_saved'])->delete();
    app()->forgetScopedInstances();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail-config.test', 'mail.mailers.smtp.port' => 2525]);

    expect(mailServer())->toBe('smtp://mail-config.test:2525');

    startNextJob();

    expect(mailServer())->toBe('smtp://mail-config.test:2525');

    resolve(MailManager::class)->useAdminSettings();

    expect(mailServer())->toBe('smtp://mail-one.test:2525');
});

it('uses the admin mail settings once they are saved', function(): void {
    expect(Igniter::usingMailerConfigFile())->toBeFalse()
        ->and(mailServer())->toBe('smtp://mail-one.test:2525')
        ->and(config('mail.from.address'))->toBe('one@example.com');
});

it('encrypts the connection from the start on port 465, whatever encryption was saved before', function(): void {
    setting()->set(['smtp_port' => 465, 'smtp_encryption' => 'tls']);

    expect(mailServer())->toBe('smtps://mail-one.test');
});

it('uses the mail config file when the application asks for it', function(): void {
    config(['mail.default' => 'array']);
    Igniter::useMailerConfigFile();
    resolve(MailManager::class)->useAdminSettings();

    expect(mailServer())->toBe('array');

    changeMailSettingsElsewhere('mail-two.test', 'two@example.com');
    startNextJob();

    expect(mailServer())->toBe('array');
});

it('picks up changed mail settings before the next queued job', function(): void {
    expect(mailServer())->toBe('smtp://mail-one.test:2525');

    changeMailSettingsElsewhere('mail-two.test', 'two@example.com');
    startNextJob();

    expect(mailServer())->toBe('smtp://mail-two.test:2525')
        ->and(config('mail.from.address'))->toBe('two@example.com');
});

it('picks up changed mail settings before the next request', function(): void {
    expect(mailServer())->toBe('smtp://mail-one.test:2525');

    changeMailSettingsElsewhere('mail-two.test', 'two@example.com');
    app()->forgetScopedInstances();
    Event::dispatch(new Routing(Request::create('/')));

    expect(mailServer())->toBe('smtp://mail-two.test:2525');
});

it('keeps the mailers it has built while the mail settings stay the same', function(): void {
    $mailer = Mail::mailer();

    startNextJob();

    expect(Mail::mailer())->toBe($mailer);
});

it('leaves the mailers alone for sync jobs', function(): void {
    $mailer = Mail::mailer();
    config(['mail.from.address' => 'changed-by-the-request@example.com']);

    startNextJob(SyncJob::class);

    expect(Mail::mailer())->toBe($mailer)
        ->and(config('mail.from.address'))->toBe('changed-by-the-request@example.com');
});
