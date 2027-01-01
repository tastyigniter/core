<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Http\Controllers;

use Exception;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\System\Classes\MailManager;
use Igniter\User\Facades\AdminAuth;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

it('loads settings page', function() {
    actingAsSuperUser()
        ->get(route('igniter.system.settings'))
        ->assertOk();
});

it('loads general settings page', function() {
    actingAsSuperUser()
        ->get(route('igniter.system.settings', ['slug' => 'edit/general']))
        ->assertOk();
});

it('flashes error when accessing restricted settings page', function() {
    $role = UserRole::factory()->create(['permissions' => ['Site.Settings' => 1]]);
    $user = User::factory()->for($role, 'role')->create();

    $this->actingAs($user, 'igniter-admin')
        ->get(route('igniter.system.settings', ['slug' => 'edit/statuses']))
        ->assertSee(lang('igniter::admin.alert_user_restricted'));
});

it('updates general settings', function() {
    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/general']), [
            'Setting' => [
                'site_name' => 'New Site Name',
                'site_email' => 'site@example.com',
                'site_logo' => 'path/to/logo.png',
                'distance_unit' => 'km',
                'default_geocoder' => 'nominatim',
                'timezone' => 'Europe/London',
                'detect_language' => 1,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertOk();

    expect(resolve(MailManager::class)->usesAdminSettings())->toBeFalse();
});

it('flashes error when updating restricted settings', function() {
    $role = UserRole::factory()->create(['permissions' => ['Site.Settings' => 1]]);
    $user = User::factory()->for($role, 'role')->create();

    $this->actingAs($user, 'igniter-admin')
        ->post(route('igniter.system.settings', ['slug' => 'edit/statuses']), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertSee(lang('igniter::admin.alert_user_restricted'));
});

it('flashes error when updates settings fails validation', function() {
    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/general']), [
            'Setting' => [
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertStatus(406);
});

it('updates extension settings and redirects to settings page', function() {
    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/general']), [
            'close' => '1',
            'Setting' => [
                'site_name' => 'New Site Name',
                'site_email' => 'site@example.com',
                'site_logo' => 'path/to/logo.png',
                'distance_unit' => 'km',
                'default_geocoder' => 'nominatim',
                'timezone' => 'Europe/London',
                'detect_language' => '1',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertOk();
});

it('sends test email', function() {
    Mail::shouldReceive('forgetMailers');
    Mail::shouldReceive('raw')->withArgs(function($content, $callback): true {
        $message = mock(Message::class);
        $message->shouldReceive('to')->andReturnSelf();
        $message->shouldReceive('subject')->with('This a test email')->andReturnSelf();
        $callback($message);

        return true;
    })->once();

    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/mail']), [
            'Setting' => [
                'sender_name' => 'Test Sender',
                'sender_email' => 'sender@example.com',
                'protocol' => 'log',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onTestMail',
        ])
        ->assertOk();

    expect(flash()->messages()->first())->message->toBe(sprintf(lang('igniter::system.settings.alert_email_sent'), AdminAuth::getStaffEmail()));
    expect(resolve(MailManager::class)->usesAdminSettings())->toBeTrue();
});

it('flashes error when sending test email fails', function() {
    Mail::shouldReceive('forgetMailers');
    Mail::shouldReceive('raw')->andThrow(new Exception('Test exception'));

    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/mail']), [
            'Setting' => [
                'sender_name' => 'Test Sender',
                'sender_email' => 'sender@example.com',
                'protocol' => 'log',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onTestMail',
        ])
        ->assertOk();

    expect(flash()->messages()->first())->message->toBe('Test exception');
});

it('applies mailer config values when config file is not used', function() {
    resolve(MailManager::class)->useAdminSettings();
    $mailManager = mock(MailManager::class)->makePartial();
    $mailManager->shouldReceive('applyMailerConfigValues')->once();
    app()->instance(MailManager::class, $mailManager);

    Event::dispatch('mailer.beforeRegister');
});

it('says the mail config file is used until the mail settings are saved', function() {
    $mailPage = route('igniter.system.settings', ['slug' => 'edit/mail']);
    $notice = 'Emails are sent with your mail configuration file until you save this page';

    actingAsSuperUser()->get($mailPage)->assertOk()->assertSee($notice);

    resolve(MailManager::class)->useAdminSettings();

    actingAsSuperUser()->get($mailPage)->assertOk()->assertDontSee($notice);
});

it('uses the admin mail settings once the mail settings page is saved', function() {
    actingAsSuperUser()
        ->post(route('igniter.system.settings', ['slug' => 'edit/mail']), [
            'Setting' => [
                'sender_name' => 'Test Sender',
                'sender_email' => 'sender@example.com',
                'protocol' => 'log',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertOk();

    expect(resolve(MailManager::class)->usesAdminSettings())->toBeTrue();
});

it('prepends use_config_file section when mailer config file is enabled', function() {
    Igniter::partialMock()->shouldReceive('usingMailerConfigFile')->andReturnTrue();

    actingAsSuperUser()
        ->get(route('igniter.system.settings', ['slug' => 'edit/mail']))
        ->assertOk()
        ->assertSee('https://tastyigniter.com/docs/advanced/mail#configuration');
});
