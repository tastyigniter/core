<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Mail;

use Carbon\Laravel\ServiceProvider as CarbonServiceProvider;
use Igniter\Flame\Mail\Mailable;
use Igniter\Flame\Translation\Models\Translation;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;

it('builds view data with restored property values', function() {
    $mailable = new Mailable;
    $mailable->viewData = ['key' => 'value'];
    $data = $mailable->buildViewData();
    expect($data)->toHaveKey('key', 'value');
});

it('sets serialized view data with current locale', function() {
    $mailable = new Mailable;
    $mailable->withSerializedData(['key' => 'value']);

    expect($mailable->viewData)->toBe(['_current_locale' => App::getLocale(), 'key' => 'value']);
});

it('builds a queued message in the language it was queued in', function(): void {
    Translation::create([
        'locale' => 'fr', 'namespace' => 'igniter', 'group' => 'default', 'item' => 'text_mail_check', 'text' => 'Bonjour',
    ]);
    $viewPath = sys_get_temp_dir().'/'.uniqid('mail-language-');
    File::makeDirectory($viewPath);
    File::put($viewPath.'/language.blade.php', implode("\n", [
        'subject = "Language"', '==', "{{ lang('igniter::default.text_mail_check') }}", '==',
        "{{ lang('igniter::default.text_mail_check') }} {{ \$date->isoFormat('MMMM') }}",
    ]));
    View::addNamespace('tests.mail', $viewPath);
    config(['mail.default' => 'array', 'queue.default' => 'sync']);

    // Sites discover this provider: it keeps dates in the app's language.
    app()->register(CarbonServiceProvider::class);
    app()->setLocale('fr');
    $mailable = AnonymousTemplateMailable::create('tests.mail::language')
        ->to('customer@example.com')
        ->withSerializedData(['date' => Carbon::parse('2027-02-10')]);
    $queued = serialize($mailable);

    // The worker that sends it later runs in the app's own language.
    app()->setLocale('en');
    $sent = Mail::mailer('array')->sendNow(unserialize($queued))->getOriginalMessage();
    File::deleteDirectory($viewPath);

    expect($sent->getTextBody())->toContain('Bonjour')
        ->and($sent->getHtmlBody())->toContain('Bonjour février')
        ->and(app()->getLocale())->toBe('en');
});

it('keeps a language set on the message itself', function(): void {
    $mailable = (new Mailable)->locale('es')->withSerializedData(['key' => 'value']);

    expect($mailable->locale)->toBe('es');
});
