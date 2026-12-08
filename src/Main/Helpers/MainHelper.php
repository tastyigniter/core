<?php

declare(strict_types=1);

namespace Igniter\Main\Helpers;

use Igniter\Flame\Pagic\Router;
use Illuminate\Support\Facades\URL;

class MainHelper
{
    public static function pageUrl(?string $path = null, array $params = []): string
    {
        if (!is_null($path)) {
            $path = resolve(Router::class)->pageUrl($path, $params);
        }

        return URL::to($path);
    }

    public static function safeRedirectUrl(mixed $url, string $fallback): string
    {
        if (!is_string($url) || $url === '' || preg_match('/[\\\\\x00-\x1F\x7F]/', $url)) {
            return $fallback;
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? $fallback : $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($host) && is_string($scheme)
        && in_array(strtolower($scheme), ['http', 'https'], true)
        && strcasecmp($host, (string)parse_url(URL::to('/'), PHP_URL_HOST)) === 0
            ? $url
            : $fallback;
    }
}
