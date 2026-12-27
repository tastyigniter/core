<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame;

use Igniter\Flame\ServiceProvider;

it('loads every config file and lets it be published', function(string $config): void {
    $published = ServiceProvider::pathsToPublish(ServiceProvider::class, 'igniter-config');

    expect(config('igniter-'.$config))->toBeArray()->not->toBeEmpty()
        ->and($published)->toContain(config_path('igniter-'.$config.'.php'));
})->with(fn(): array => array_map(
    fn(string $path): string => basename($path, '.php'),
    glob(dirname(__DIR__, 3).'/config/*.php'),
));
