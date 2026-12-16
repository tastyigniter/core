<?php

declare(strict_types=1);

namespace Igniter\Tests\Admin;

it('builds admin text colours readable on white (WCAG AA)', function(string $variable): void {
    $scss = file_get_contents(__DIR__.'/../../../resources/scss/helpers/_variables.scss');
    preg_match('/^\$'.$variable.': #([0-9A-Fa-f]{6}) !default;/m', $scss, $matches);

    $channel = function(string $hex): float {
        $value = hexdec($hex) / 255;

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    };
    $luminance = 0.2126 * $channel(substr($matches[1], 0, 2)) + 0.7152 * $channel(substr($matches[1], 2, 2)) + 0.0722 * $channel(substr($matches[1], 4, 2));

    expect(1.05 / ($luminance + 0.05))->toBeGreaterThanOrEqual(4.5);
})->with(['orange', 'success']);
