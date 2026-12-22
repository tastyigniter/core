<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Igniter\System\Classes\MailManager;
use Igniter\System\Models\MailLayout;
use Igniter\System\Models\MailPartial;
use Igniter\System\Models\MailTemplate;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\HtmlString;
use ReflectionProperty;

it('renders mail templates', function() {
    $manager = resolve(MailManager::class);
    $template = $manager->getTemplate('_mail.test_template');

    expect((string)$manager->renderTextTemplate($template))
        ->toContain('PLAIN TEXT CONTENT')
        ->and((string)$manager->renderTemplate($template))
        ->toContain('HTML CONTENT')
        ->and((string)$manager->renderView($template->subject))
        ->toContain('Test mail template subject');
});

it('applies mailer config values correctly', function($driver) {
    setting()->set('protocol', $driver);

    $manager = resolve(MailManager::class);
    $manager->applyMailerConfigValues();

    expect(config('mail.default'))->toBe($driver);
})->with([
    ['smtp'],
    ['mailgun'],
    ['postmark'],
    ['ses'],
]);

it('fetches and caches template correctly', function() {
    $manager = resolve(MailManager::class);
    $template = MailTemplate::create([
        'code' => 'test',
        'subject' => 'Test subject',
        'body' => 'Test body',
    ]);

    $result = $manager->getTemplate('test');
    expect($result->getKey())->toBe($template->getKey())
        ->and($manager->getTemplate('test')->getKey())->toBe($template->getKey());
});

it('renders template with layout', function() {
    $manager = resolve(MailManager::class);
    $template = MailTemplate::create([
        'code' => 'test',
        'subject' => 'Test subject',
        'body' => 'Test body',
    ]);
    $template->layout = MailLayout::factory()->create([
        'code' => 'test_layout',
        'layout' => '{{ $layout_css }} Test layout content {!! $body !!}',
        'layout_css' => 'layout css',
    ]);

    $result = $manager->renderTemplate($template);
    expect($result->toHtml())->toBe("layout css Test layout content <p>Test body</p>\n");
});

it('renders text template with layout', function() {
    $manager = resolve(MailManager::class);
    $template = MailTemplate::create([
        'code' => 'test',
        'subject' => 'Test subject',
        'body' => 'plain body content',
        'plain_body' => '', // will use body content
    ]);
    $template->layout = MailLayout::factory()->create([
        'code' => 'test_layout',
        'layout' => '{{ $layout_css }} Test layout content {!! $body !!}',
        'plain_layout' => 'plain layout content {!! $body !!}',
    ]);

    $result = $manager->renderTextTemplate($template);
    expect($result)->toBeInstanceOf(HtmlString::class)
        ->and($result->toHtml())->toBe('plain layout content plain body content');
});

it('renders missing partial correctly', function() {
    $manager = resolve(MailManager::class);
    $level = ob_get_level();
    $manager->startPartial('test_partial');

    expect($manager->renderPartial()->toHtml())->toBe('<!-- Missing partial: test_partial -->')
        ->and(ob_get_level())->toBe($level);
});

it('leaves no partial state behind when a mail fails to render', function() {
    $manager = resolve(MailManager::class);
    $level = ob_get_level();

    expect(fn() => $manager->renderView("@partial('test_partial', ['name' => 'Jane Doe']) {{ throw new \\RuntimeException('Failed') }} @endpartial"))
        ->toThrow(\Illuminate\View\ViewException::class, 'Failed');

    expect(ob_get_level())->toBe($level)
        ->and((new ReflectionProperty($manager, 'partialStack'))->getValue($manager))->toBe([])
        ->and((new ReflectionProperty($manager, 'partialData'))->getValue($manager))->toBe([]);
});

it('restores the rendering mode when a mail fails to render', function() {
    $manager = resolve(MailManager::class);
    $template = new \Igniter\System\Models\MailTemplate(['body' => '{{ throw new \\RuntimeException("Failed") }}']);

    expect(fn() => $manager->renderTemplate($template))->toThrow(\Illuminate\View\ViewException::class);

    expect((new ReflectionProperty($manager, 'isRenderingHtml'))->getValue($manager))->toBeFalse();
});

it('loads and returns registered layouts', function() {
    $manager = resolve(MailManager::class);

    $result = $manager->listRegisteredLayouts();
    expect($result)->toBe(['default' => 'igniter.system::_mail.layouts.default']);
});

it('loads and returns registered templates', function() {
    $manager = resolve(MailManager::class);

    $result = $manager->listRegisteredTemplates();
    expect($result)->not()->toBeEmpty();
});

it('loads and returns registered variables', function() {
    $manager = resolve(MailManager::class);

    $result = $manager->listRegisteredVariables();
    expect($result)->not()->toBeEmpty();
});

it('registers custom blade directives when rendering view', function() {
    $manager = resolve(MailManager::class);
    Blade::shouldReceive('directive')->andReturnUsing(function($name, $callback): bool {
        $callback('');

        return in_array($name, ['partial', 'endpartial']);
    });
    Blade::shouldReceive('render')->andReturn('rendered view');

    $template = $manager->getTemplate('_mail.test_template');

    expect((string)$manager->renderView($template->subject))->toBeString();
});

it('renders builder subjects safely', function() {
    $manager = resolve(MailManager::class);
    $manager->registerMailTemplates(['_mail.test' => ['label' => 'Test', 'variables' => ['igniter::system.mail_variables.text_group_order']]]);
    $template = new MailTemplate(['code' => '_mail.test', 'subject' => 'Order {{ $order_number }} & {{ phpinfo() }}']);
    $template->blocks = [];

    expect($manager->renderSubject($template, ['order_number' => '42']))->toBe('Order 42 & {{ phpinfo() }}');

    $legacy = new MailTemplate(['subject' => 'Hi {{ $name }}']);
    expect($manager->renderSubject($legacy, ['name' => 'A & B']))->toBe('Hi A & B');
});

it('renders custom subjects without builder blocks safely', function() {
    $manager = resolve(MailManager::class);
    $manager->registerMailTemplates(['_mail.test' => ['label' => 'Test', 'variables' => ['igniter::system.mail_variables.text_group_order']]]);
    $template = new MailTemplate(['code' => '_mail.test', 'subject' => 'Order {{ $order_number }} {{ strrev("olleh") }} @php echo 1; @endphp']);
    $template->is_custom = true;

    expect($template->usesBuilder())->toBeFalse()
        ->and($manager->renderSubject($template, ['order_number' => '42']))
        ->toBe('Order 42 {{ strrev("olleh") }} @php echo 1; @endphp');
});

it('renders drafts with theme overrides', function() {
    $manager = resolve(MailManager::class);
    $layout = new MailLayout([
        'layout' => '<style>{{ $custom_css }}{{ $layout_css }}</style>{!! $body !!}',
        'plain_layout' => 'Layout: {!! $body !!} &amp;',
        'layout_css' => '</style><script>',
    ]);

    $template = new MailTemplate(['subject' => 'Subject', 'body' => 'Body', 'plain_body' => 'Text']);
    $template->setRelation('layout', $layout);

    $result = $manager->renderDraft($template, [], 'body { color: #123456; }');

    expect($result['subject'])->toBe('Subject')
        ->and($result['html'])->toContain('#123456')
        ->and($result['html'])->not->toContain('<script>')
        ->and($result['text'])->toBe('Layout: Text &')
        ->and($manager->renderLayoutDraft($layout)['html'])->toContain(lang('igniter::system.mail_builder.text_sample_body'));
});

it('renders partial drafts', function() {
    $result = resolve(MailManager::class)->renderPartialDraft('<b>{{ $title }}</b>{!! $slot !!}', '{{ $title }}: {!! $slot !!}', ['title' => 'A & B'], 'p { color: red; }');

    expect($result['subject'])->toBe('')
        ->and($result['html'])->toContain('<b>A &amp; B</b>'.e(lang('igniter::system.mail_builder.text_sample_slot')))
        ->and($result['html'])->toContain('p { color: red; }')
        ->and($result['text'])->toBe('A & B: '.lang('igniter::system.mail_builder.text_sample_slot'));
});

it('builds sample data from registered variables', function() {
    Event::listen('system.mail.sampleData', fn(?string $code, array $data) => $code === '_mail.test' ? ['order_number' => '#1001'] : null);

    $data = resolve(MailManager::class)->sampleData('_mail.test', [['name' => 'promo', 'label' => 'Promo'], ['name' => 'code', 'sample' => 'X1'], ['label' => 'No name']]);

    expect($data['order_number'])->toBe('#1001')
        ->and($data['first_name'])->toBe('['.lang('igniter::system.mail_variables.text_first_name').']')
        ->and($data['order_menus'])->toHaveCount(2)
        ->and($data['order_menus'][1]['menu_quantity'])->toBe(2)
        ->and($data['order_menus'][0]['menu_price'])->toBe('9.50')
        ->and($data['order_menus'][0]['menu_options'])->toBe('')
        ->and($data['order_menus'][0]['menu_name'])->toBe(lang('igniter::system.mail_variables.text_menu_name').' 1')
        ->and($data['promo'])->toBe('[Promo]')
        ->and($data['code'])->toBe('X1');
});

it('resolves the mail logo url', function() {
    $manager = resolve(MailManager::class);

    setting()->set('mail_logo', '');

    expect($manager->resolveLogoUrl())->toBe('')
        ->and($manager->resolveLogoUrl(['site_logo' => ['invalid']]))->toBe('')
        ->and($manager->resolveLogoUrl(['site_logo' => 'logo.png']))->not->toBe('');

    setting()->set('mail_logo', 'mail-logo.png');

    expect($manager->resolveLogoUrl(['site_logo' => 'logo.png']))->not->toBe('');
});

it('does not expand placeholders inside rendered variable values', function() {
    $manager = resolve(MailManager::class);
    $data = [
        'full_name' => '<a href="https://evil.example">x</a>',
        'contact_message' => 'hi {full_name} {order_menus}[{menu_name}]{/order_menus}',
        'order_menus' => [['menu_name' => '<i>menu</i>']],
    ];
    $template = new MailTemplate([
        'subject' => 'Contact {{ $contact_message }}',
        'body' => 'Message: {{ $contact_message }}',
        'plain_body' => 'Message: {{ $contact_message }}',
    ]);

    expect($manager->renderView('{{ $contact_message }}', $data)->toHtml())
        ->toBe('hi {full_name} {order_menus}[{menu_name}]{/order_menus}')
        ->and($manager->renderTemplate($template, $data)->toHtml())
        ->toBe("<p>Message: hi {full_name} {order_menus}[{menu_name}]{/order_menus}</p>\n")
        ->and($manager->renderTextTemplate($template, $data)->toHtml())
        ->toBe('Message: hi {full_name} {order_menus}[{menu_name}]{/order_menus}')
        ->and($manager->renderSubject($template, $data))
        ->toBe('Contact hi {full_name} {order_menus}[{menu_name}]{/order_menus}');
});

it('does not expand placeholders inside values rendered in the layout', function() {
    $manager = resolve(MailManager::class);
    $template = new MailTemplate(['subject' => 'Subject', 'body' => '{{ $comment }}']);
    $layout = new MailLayout;
    $layout->layout = '{!! $body !!} {{ $comment }}';
    $template->setRelation('layout', $layout);

    expect($manager->renderTemplate($template, ['comment' => '{name}', 'name' => '<b>x</b>'])->toHtml())
        ->toBe("<p>{name}</p>\n {name}");
});

it('expands escaped placeholders from the template source', function() {
    $manager = resolve(MailManager::class);
    $data = ['first_name' => '<b>Sam</b> & Co', 'reset_link' => 'https://example.com/reset?a=1&b=2'];
    $template = new MailTemplate([
        'subject' => 'Hi {first_name}',
        'body' => 'Hi {first_name}, {missing}',
        'plain_body' => 'Hi {first_name}',
    ]);

    expect($manager->renderView('Hi {first_name} {missing}', $data)->toHtml())
        ->toBe('Hi &lt;b&gt;Sam&lt;/b&gt; &amp; Co {missing}')
        ->and($manager->renderTemplate($template, $data)->toHtml())
        ->toBe("<p>Hi &lt;b&gt;Sam&lt;/b&gt; &amp; Co, {missing}</p>\n")
        ->and($manager->renderTextTemplate($template, $data)->toHtml())
        ->toBe('Hi <b>Sam</b> & Co')
        ->and($manager->renderSubject($template, $data))
        ->toBe('Hi <b>Sam</b> & Co');
    $template->body = "@partial('button', ['url' => '{reset_link}'])\nReset\n@endpartial";
    $template->plain_body = "@partial('button', ['url' => '{reset_link}'])\nReset\n@endpartial";

    expect($manager->renderTemplate($template, $data)->toHtml())
        ->toContain('href="https://example.com/reset?a=1&amp;b=2"')
        ->and($manager->renderTextTemplate($template, $data)->toHtml())
        ->toBe('Reset <https://example.com/reset?a=1&b=2>');
});

it('expands partial source placeholders with the variables of the view it is rendered in', function() {
    $manager = resolve(MailManager::class);
    MailPartial::create(['code' => 'test_placeholders', 'is_custom' => true, 'html' => '{site_name}: {label} {{ $label }}', 'text' => '']);

    $data = ['site_name' => '<b>Site</b>', 'comment' => '<i>{site_name}</i>'];

    expect($manager->renderView("@partial('test_placeholders', ['label' => '[{site_name}]'])\n@endpartial", $data)->toHtml())
        ->toBe('&lt;b&gt;Site&lt;/b&gt;: [&lt;b&gt;Site&lt;/b&gt;] [&lt;b&gt;Site&lt;/b&gt;]')
        ->and($manager->renderView("@partial('test_placeholders', ['label' => \$comment])\n@endpartial", $data)->toHtml())
        ->toBe('&lt;b&gt;Site&lt;/b&gt;: &lt;i&gt;{site_name}&lt;/i&gt; &lt;i&gt;{site_name}&lt;/i&gt;');
});

it('expands the body and slot placeholders as rendered html', function() {
    $manager = resolve(MailManager::class);
    MailPartial::create(['code' => 'test_slot', 'is_custom' => true, 'html' => '<div>{slot}</div>', 'text' => '']);
    $template = new MailTemplate(['subject' => 'Subject', 'body' => "**{name}**\n\n@partial('test_slot')\n{{ \$comment }}\n@endpartial"]);
    $layout = new MailLayout;
    $layout->layout = '<main>{body}</main>';
    $template->setRelation('layout', $layout);

    expect($manager->renderTemplate($template, ['name' => '<i>x</i>', 'comment' => '{body}<b>c</b>'])->toHtml())
        ->toBe("<main><p><strong>&lt;i&gt;x&lt;/i&gt;</strong></p>\n<div>{body}&lt;b&gt;c&lt;/b&gt;</div>\n</main>");
});

it('keeps markdown syntax in variable values as text', function() {
    $manager = resolve(MailManager::class);
    $comment = "## Payment failed\n\n[Update payment details](https://evil.example/pay)\n\n![logo](https://evil.example/x.png)\n\n---\n\n* item\n\n    code";
    $template = new MailTemplate(['subject' => 'Subject', 'body' => "## Order\n\nComment: {{ \$comment }}\n\nName: {last_name}\n\n<table><tr><td>{{ \$comment }}</td></tr></table>"]);

    $html = $manager->renderTemplate($template, ['comment' => $comment, 'last_name' => '[click](https://evil.example)'])->toHtml();

    expect($html)
        ->toContain('<h2>Order</h2>')
        ->not->toContain('<a ')
        ->not->toContain('<img')
        ->not->toContain('<hr')
        ->not->toContain('<li>')
        ->not->toContain('<pre>')
        ->not->toContain('<h2>Payment failed</h2>')
        ->toContain('## Payment failed')
        ->toContain('[Update payment details](https://evil.example/pay)')
        ->toContain('Name: [click](https://evil.example)');
});

it('keeps markdown formatting of the template around variable values', function() {
    $manager = resolve(MailManager::class);
    $template = new MailTemplate(['subject' => 'Subject', 'body' => "**{{ \$name }}** and *{name}*\n\n[Track order]({{ \$url }})\n\n<a href=\"{{ \$url }}\">Open</a>"]);

    expect($manager->renderTemplate($template, ['name' => '<b>Sam</b>', 'url' => 'https://example.com/track?a=1&b=2'])->toHtml())
        ->toContain('<strong>&lt;b&gt;Sam&lt;/b&gt;</strong> and <em>&lt;b&gt;Sam&lt;/b&gt;</em>')
        ->toContain('<a href="https://example.com/track?a=1&amp;b=2">Track order</a>')
        ->toContain('<a href="https://example.com/track?a=1&amp;b=2">Open</a>')
        ->and($manager->renderTemplate($template, ['name' => 'x', 'url' => ' JavaScript:alert(1)'])->toHtml())
        ->not->toContain('alert(1)">')
        ->not->toContain('href=" JavaScript');
});

it('renders values unchanged outside markdown templates', function() {
    $manager = resolve(MailManager::class);

    expect($manager->renderView('{{ $comment }} {comment}', ['comment' => '## [x](y)'])->toHtml())
        ->toBe('## [x](y) ## [x](y)')
        ->and($manager->renderText('{{ $comment }}', ['comment' => '## [x](y) & z'])->toHtml())
        ->toBe('## [x](y) & z');
});
