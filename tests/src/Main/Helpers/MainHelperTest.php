<?php

declare(strict_types=1);

namespace Igniter\Tests\Main\Helpers;

use Igniter\Main\Helpers\MainHelper;

it('keeps redirect urls on this site', function(string $url): void {
    expect(MainHelper::safeRedirectUrl($url, '/fallback'))->toBe($url)
        ->and(safe_redirect_url($url, '/fallback'))->toBe($url);
})->with([
    'path' => ['/account/orders'],
    'path with query' => ['/account/order/5?hash=abc&step=pay'],
    'root' => ['/'],
    'absolute url on this host' => fn(): string => url('/account'),
    'absolute url with upper case host and scheme' => fn(): string => 'HTTP://'.strtoupper((string)parse_url(url('/'), PHP_URL_HOST)).'/account',
]);

it('replaces redirect urls that leave this site with the fallback', function(mixed $url): void {
    expect(MainHelper::safeRedirectUrl($url, '/fallback'))->toBe('/fallback')
        ->and(safe_redirect_url($url, '/fallback'))->toBe('/fallback');
})->with([
    'external url' => ['https://evil.test/login'],
    'protocol relative url' => ['//evil.test/login'],
    'backslash after slash' => ['/\\evil.test'],
    'backslashes' => ['\\\\evil.test'],
    'tab inside protocol relative url' => ["/\t/evil.test"],
    'newline' => ["/account\n"],
    'delete character' => ["/account\x7F"],
    'host that starts with this host' => fn(): string => rtrim(url('/'), '/').'.evil.test/login',
    'credentials before another host' => fn(): string => rtrim(url('/'), '/').'@evil.test/login',
    'javascript scheme' => ['javascript:alert(1)'],
    'other scheme on this host' => fn(): string => 'ftp://'.parse_url(url('/'), PHP_URL_HOST).'/file',
    'relative path without leading slash' => ['account/orders'],
    'url without host' => ['https:///evil.test'],
    'empty string' => [''],
    'null' => [null],
    'array' => [['/account']],
]);
