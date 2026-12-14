<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Igniter\System\Classes\MailPlaceholders;

it('expands escaped scalar placeholders from the source only', function() {
    $placeholders = new MailPlaceholders(['name' => '<b>x</b>', 'count' => 2, 'flag' => null, 'items' => []]);

    $protected = $placeholders->protect('{name} {count} {flag} {unknown} {items} {{ $name }}');

    expect($protected)->not->toContain('{name}')
        ->and($protected)->toContain('{unknown} {items} {{ $name }}')
        ->and($placeholders->restore(str_replace('{{ $name }}', '{name}', $protected)))
        ->toBe('&lt;b&gt;x&lt;/b&gt; 2  {unknown} {items} {name}');
});

it('expands list placeholders with escaped row values', function() {
    $placeholders = new MailPlaceholders([
        'site_name' => 'Site',
        'order_menus' => [
            ['menu_name' => '<i>Pizza</i>', 'menu_options' => [['option_name' => 'Cheese'], ['option_name' => '<b>Ham</b>']]],
            'not a row',
            ['menu_name' => 'Salad', 'menu_options' => []],
        ],
    ]);

    $protected = $placeholders->protect('{order_menus}[{menu_name}{menu_options}({option_name}){/menu_options} {site_name} {missing}]{/order_menus}');

    expect($placeholders->restore($protected))
        ->toBe('[&lt;i&gt;Pizza&lt;/i&gt;(Cheese)(&lt;b&gt;Ham&lt;/b&gt;) {site_name} {missing}][Salad {site_name} {missing}]');
});

it('keeps lists of unknown or scalar variables as text', function() {
    $placeholders = new MailPlaceholders(['name' => 'x']);

    expect($placeholders->restore($placeholders->protect('{name}a{/name} {list}b{/list}')))
        ->toBe('xa{/name} {list}b{/list}');
});

it('leaves output without markers unchanged', function() {
    $placeholders = new MailPlaceholders(['name' => 'x']);
    $placeholders->protect('{name}');

    expect($placeholders->restore('{name} {list}{name}{/list}'))->toBe('{name} {list}{name}{/list}');
});

it('keeps nested list placeholders as text when the row field is not a list', function() {
    $placeholders = new MailPlaceholders([
        'order_menus' => [['menu_name' => 'Pizza', 'menu_options' => 'none']],
    ]);

    $protected = $placeholders->protect('{order_menus}[{menu_name}{menu_options}({menu_name}){/menu_options}]{/order_menus}');

    expect($placeholders->restore($protected))->toBe('[Pizza{menu_options}(Pizza){/menu_options}]');
});
