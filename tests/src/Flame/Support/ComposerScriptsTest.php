<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Support;

use Composer\Composer;
use Composer\Config;
use Composer\Script\Event;
use Igniter\Flame\Support\ComposerScripts;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\File;

it('deletes the cached addons file after autoload dump', function(bool $cacheExists) {
    $workingDir = sys_get_temp_dir().'/composer-scripts-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($workingDir.'/bootstrap/cache');
    $cachedAddonsPath = $workingDir.'/bootstrap/cache/addons.php';
    if ($cacheExists) {
        File::put($cachedAddonsPath, '<?php return [];');
    }

    $config = mock(Config::class);
    $config->shouldReceive('get')->with('vendor-dir')->andReturn(dirname(__DIR__, 4).'/vendor');
    $composer = mock(Composer::class);
    $composer->shouldReceive('getConfig')->andReturn($config);
    $event = mock(Event::class);
    $event->shouldReceive('getComposer')->andReturn($composer);

    $originalApp = Container::getInstance();
    $originalCwd = getcwd();
    chdir($workingDir);

    try {
        ComposerScripts::postAutoloadDump($event);
    } finally {
        chdir($originalCwd);
        Container::setInstance($originalApp);
    }

    expect(file_exists($cachedAddonsPath))->toBeFalse();

    File::deleteDirectory($workingDir);
})->with([
    'cache file exists' => [true],
    'cache file missing' => [false],
]);
