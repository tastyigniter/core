<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Facades\Igniter\System\Helpers\SystemHelper;
use Igniter\Flame\Composer\Manager as ComposerManager;
use Igniter\Flame\Database\Migrations\Migrator;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Models\Theme;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Classes\HubManager;
use Igniter\System\Classes\PackageInfo;
use Igniter\System\Classes\UpdateManager;
use Igniter\System\Classes\WorkerReloader;
use Igniter\System\Database\Seeds\DatabaseSeeder;
use Igniter\System\Models\Extension;
use Igniter\System\Models\Settings;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

it('logs messages correctly', function() {
    $updateManager = resolve(UpdateManager::class);
    $updateManager->log('Test message');

    expect($updateManager->getLogs())->toBe(['Test message']);
});

it('resets logs correctly', function() {
    $updateManager = resolve(UpdateManager::class);
    $updateManager->log('Test message');
    $updateManager->resetLogs();

    expect($updateManager->getLogs())->toBe([]);
});

it('logs error if migration table not found during down', function() {
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('usingConnection')->withArgs(function($database, $callback): true {
        $callback();

        return true;
    })->once();
    $updateManager = new UpdateManager;
    $migrator->shouldReceive('repositoryExists')->andReturn(false);

    $updateManager->down();
    expect($updateManager->getLogs())->toContain('<error>Migration table not found.</error>');
});

it('rolls back extensions and core migrations during down', function() {
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('repositoryExists')->andReturn(true);
    $migrator->shouldReceive('resetAll')->times(2);
    Igniter::shouldReceive('migrationPath')->andReturn([
        'test.extension' => 'path/to/migrations',
    ]);
    $migrator->shouldReceive('setOutput');
    $migrator->shouldReceive('usingConnection')->withArgs(function($database, $callback): true {
        $callback();

        return true;
    })->once();
    Igniter::shouldReceive('coreMigrationPath')->andReturn([
        'igniter.system' => ['path/to/migrations'],
    ]);
    $updateManager = new UpdateManager;
    $outputMock = mock(OutputInterface::class);
    $outputMock->shouldReceive('writeln');

    $updateManager->setLogsOutput($outputMock);

    $updateManager->down();

    $logs = $updateManager->getLogs();

    expect($logs[0])->toContain('<info>Purging extension test.extension</info>')
        ->and($logs[1])->toContain('<info>Rolling back igniter.system</info>')
        ->and($logs[2])->toContain('<info>Rolled back igniter.system</info>');
});

it('runs core and extension migrations during migrate', function() {
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('usingConnection')->withArgs(function($database, $callback): true {
        $callback();

        return true;
    })->once();
    $migrator->shouldReceive('setOutput');
    $migrator->shouldReceive('runGroup')->twice();
    $databaseSeeder = mock(DatabaseSeeder::class)->makePartial();
    $databaseSeeder->shouldReceive('run');

    app()->instance(DatabaseSeeder::class, $databaseSeeder);
    $updateManager = new UpdateManager;
    $outputMock = mock(OutputInterface::class);
    $outputMock->shouldReceive('writeln');

    $updateManager->setLogsOutput($outputMock);

    $updateManager->migrate();

    expect($updateManager->getLogs())->toBeEmpty();
});

it('migrates each extension after the extensions it requires', function() {
    $composerManager = mock(ComposerManager::class);
    app()->instance(ComposerManager::class, $composerManager);
    $composerManager->shouldReceive('listInstalledPackages')->andReturn(collect([
        'acme.reviews' => ['name' => 'acme/ti-ext-reviews', 'require' => ['tastyigniter/ti-ext-local' => '^4.0', 'php' => '^8.3']],
        'acme.payouts' => ['name' => 'acme/ti-ext-payouts', 'extra' => ['tastyigniter-extension' => ['require' => ['igniter.payregister']]]],
        'acme.cycle' => ['name' => 'acme/ti-ext-cycle', 'require' => ['acme/ti-ext-other' => '*']],
        'acme.other' => ['name' => 'Acme/TI-Ext-Other', 'require' => ['acme/ti-ext-cycle' => '*']],
        'igniter.local' => ['name' => 'tastyigniter/ti-ext-local', 'require' => ['tastyigniter/core' => '^4.0']],
        'igniter.payregister' => ['name' => 'tastyigniter/ti-ext-payregister'],
    ]));
    Igniter::shouldReceive('coreMigrationPath')->andReturn(['igniter.system' => '/core']);
    Igniter::shouldReceive('migrationPath')->andReturn([
        'acme.cycle' => '/cycle',
        'acme.other' => '/other',
        'acme.payouts' => '/payouts',
        'acme.reviews' => '/reviews',
        'acme.unknown' => '/unknown',
        'igniter.local' => '/local',
        'igniter.payregister' => '/payregister',
    ]);

    $groups = [];
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('usingConnection')->withArgs(function($database, $callback): true {
        $callback();

        return true;
    });
    $migrator->shouldReceive('runGroup')->andReturnUsing(function(array $paths) use (&$groups): void {
        $groups[] = array_keys($paths);
    });
    $databaseSeeder = mock(DatabaseSeeder::class)->makePartial();
    $databaseSeeder->shouldReceive('run');
    app()->instance(DatabaseSeeder::class, $databaseSeeder);

    (new UpdateManager)->migrate();

    expect($groups[1])->toBe([
        'acme.other',
        'acme.cycle',
        'igniter.payregister',
        'acme.payouts',
        'igniter.local',
        'acme.reviews',
        'acme.unknown',
    ]);
});

it('logs error if unable to find migrations for extension during migrate', function() {
    $updateManager = new UpdateManager;
    Igniter::shouldReceive('migrationPath')->andReturn([]);

    $updateManager->migrateExtension('nonexistent-extension');

    expect($updateManager->getLogs())->toContain('<error>Unable to find migrations for:</error> nonexistent-extension');
});

it('migrates extension correctly', function() {
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('setOutput');
    $updateManager = new UpdateManager;
    Igniter::shouldReceive('migrationPath')->andReturn(['test.extension' => ['/path/to/migrations']]);
    $outputMock = mock(OutputInterface::class);
    $outputMock->shouldReceive('writeln');

    $updateManager->setLogsOutput($outputMock);
    $migrator->shouldReceive('runGroup')->once();

    $updateManager->migrateExtension('test.extension');

    expect($updateManager->getLogs())->toContain('<info>Migrating extension test.extension</info>');
});

it('logs error if migration table not found during purge extension', function() {
    $updateManager = new UpdateManager;
    Igniter::shouldReceive('migrationPath')->andReturn([]);

    $updateManager->purgeExtension('nonexistent.extension');

    expect($updateManager->getLogs())->toContain('<error>Unable to find migrations for:</error> nonexistent.extension');
});

it('logs error if unable to find migrations for extension during rollback', function() {
    $updateManager = new UpdateManager;
    Igniter::shouldReceive('migrationPath')->andReturn([]);

    $updateManager->rollbackExtension('nonexistent-extension');

    expect($updateManager->getLogs())->toContain('<error>Unable to find migrations for:</error> nonexistent-extension');
});

it('rolls back extension migrations correctly', function() {
    $migrator = mock(Migrator::class);
    app()->instance('migrator', $migrator);
    $migrator->shouldReceive('setOutput');
    $updateManager = new UpdateManager;
    $migrator->shouldReceive('rollbackAll')->once();
    Igniter::shouldReceive('migrationPath')->andReturn(['test.extension' => ['/path/to/migrations']]);
    $outputMock = mock(OutputInterface::class);
    $outputMock->shouldReceive('writeln');

    $updateManager->setLogsOutput($outputMock);

    $updateManager->rollbackExtension('test.extension');

    expect($updateManager->getLogs())->toContain('<info>Rolling back extension test.extension</info>');
});

it('returns empty result when no outdated items are found', function() {
    Cache::shouldReceive('get')->with('hub_updates')->andReturn(null);
    Cache::shouldReceive('put')->once();
    app()->instance(ComposerManager::class, $composerManager = mock(ComposerManager::class));
    $composerManager->shouldReceive('listInstalledPackages')->andReturn(collect([]));
    $composerManager->shouldReceive('assertSchema')->once();
    $composerManager->shouldReceive('outdated')->once();

    $manager = new UpdateManager;
    $result = $manager->requestUpdateList();

    expect($result['count'])->toBe(0)
        ->and($result['items'])->toBeEmpty()
        ->and($result['ignoredItems'])->toBeEmpty();
});

it('requests for items to update', function() {
    mockRequestUpdateItems();
    $manager = new UpdateManager;
    $result = $manager->requestUpdateList();

    expect($result['count'])->toBe(2)
        ->and($result['items'])->toBeCollection()
        ->and($result['items']->get(0)->code)->toBe('tastyigniter')
        ->and($result['items']->get(1)->code)->toBe('igniter.test')
        ->and($result['ignoredItems'])->toBeCollection()
        ->and($result['ignoredItems']->get(0)->code)->toBe('igniter.ignored');
});

it('adds release notes to items to update', function() {
    mockRequestUpdateItems(Http::response(['data' => [
        [
            'name' => 'tastyigniter/test-extension',
            'tags' => [
                ['tag' => 'v1.1.0', 'description' => '- Fixed a bug', 'published_at' => '2026-12-01T10:00:00.000000Z'],
            ],
        ],
    ]]));

    $result = (new UpdateManager)->requestUpdateList();

    $testExtension = $result['items']->firstWhere('code', 'igniter.test');
    $core = $result['items']->firstWhere('code', 'tastyigniter');

    expect($testExtension->tags)->toBe(['data' => [
        ['tag' => 'v1.1.0', 'description' => '- Fixed a bug', 'published_at' => '2026-12-01T10:00:00.000000Z'],
    ]])
        ->and($testExtension->changeLogUnavailable)->toBeFalse()
        ->and($core->tags)->toBe(['data' => []]);

    Http::assertSent(fn($request): bool => $request->url() === 'https://api.tastyigniter.com/v2/core/release-notes'
        && $request['items'] === [
            ['name' => 'tastyigniter/core', 'from' => '1.0.0', 'to' => '1.1.0'],
            ['name' => 'tastyigniter/test-extension', 'from' => '1.0.0', 'to' => '1.1.0'],
            ['name' => 'tastyigniter/ignored-extension', 'from' => '1.0.0', 'to' => '1.1.0'],
        ]);
});

it('marks release notes unavailable when the hub request fails', function() {
    mockRequestUpdateItems(Http::response(['message' => 'Server error'], 500));

    $result = (new UpdateManager)->requestUpdateList();

    expect($result['items'])->not->toBeEmpty();
    $result['items']->each(fn(PackageInfo $item) => expect($item->changeLogUnavailable)->toBeTrue()
        ->and($item->tags)->toBe(['data' => []]));
});

it('excludes core updates when core updates are disabled', function() {
    config(['igniter-system.disableCoreUpdates' => true]);
    mockRequestUpdateItems();
    $manager = new UpdateManager;
    $result = $manager->requestUpdateList();

    expect($result['count'])->toBe(1)
        ->and($result['items'])->toBeCollection()
        ->and($result['items']->get(0)->code)->toBe('igniter.test');
});

it('returns true if last check is due', function() {
    mockRequestUpdateItems();
    $updateManager = resolve(UpdateManager::class);

    expect($updateManager->isLastCheckDue())->toBeTrue();
});

it('applies carte info correctly', function() {
    $expectedResponse = [
        'data' => [
            'name' => 'Test Site',
            'url' => 'https://test-site.com',
        ],
        'meta' => [
            'licence' => [
                'bound' => true,
                'bound_url' => 'https://test-site.com',
                'matches_request' => true,
                'alert' => [
                    'code' => 'installation_bound',
                    'message' => 'This installation is bound to your site licence.',
                ],
            ],
        ],
    ];
    Http::fake(['https://api.tastyigniter.com/v2/site/detail' => Http::response($expectedResponse)]);
    $updateManager = resolve(UpdateManager::class);
    app()->setBasePath(__DIR__.'/../Fixtures');

    $result = $updateManager->applyCarte('test-key');

    expect($result)->toBeArray()
        ->and($result['licence']['alert']['code'])->toBe('installation_bound')
        ->and(setting()->getPref('carte_key'))->toBe('test-key')
        ->and($updateManager->getCarteInfo())->toBe($result)
        ->and($updateManager->hasValidCarte())->toBeTrue()
        ->and($updateManager->hasLicenceWarning())->toBeFalse();

    $updateManager->clearCarte();

    expect(setting()->getPref('carte_key'))->toBeNull()
        ->and($updateManager->hasValidCarte())->toBeFalse();
});

it('detects licence warnings', function() {
    $updateManager = new UpdateManager;

    expect($updateManager->hasLicenceWarning([
        'licence' => ['alert' => ['code' => 'installation_bound']],
    ]))->toBeFalse()
        ->and($updateManager->hasLicenceWarning([
            'licence' => ['alert' => ['code' => 'installation_unbound']],
        ]))->toBeTrue()
        ->and($updateManager->hasLicenceWarning([
            'licence' => ['alert' => ['code' => 'installation_mismatch']],
        ]))->toBeTrue();
});

it('syncs carte licence metadata', function() {
    $updateManager = resolve(UpdateManager::class);
    app()->setBasePath(__DIR__.'/../Fixtures');

    $updateManager->setCarte('test-key', [
        'id' => 1,
        'name' => 'Test Site',
        'url' => 'https://test-site.com',
        'owner' => 'Test Owner',
    ]);

    Http::fake(['https://api.tastyigniter.com/v2/site/detail' => Http::response([
        'data' => [
            'id' => 1,
            'name' => 'Test Site',
            'url' => 'https://test-site.com',
            'owner' => 'Test Owner',
        ],
        'meta' => [
            'licence' => [
                'bound' => false,
                'matches_request' => false,
                'alert' => [
                    'code' => 'installation_unbound',
                    'message' => 'This installation is not yet bound to your site licence.',
                ],
            ],
        ],
    ])]);

    $updateManager->syncCarteLicence();

    expect($updateManager->getCarteInfo()['licence']['alert']['code'])->toBe('installation_unbound')
        ->and($updateManager->hasLicenceWarning())->toBeTrue();
});

it('returns extensions installed items correctly', function() {
    Extension::create(['name' => 'extension1', 'version' => '1.0.0']);
    Theme::create(['code' => 'test-installed-theme', 'name' => 'Test installed theme', 'version' => '1.0.0']);
    $expectedResponse = [
        'data' => [
            ['code' => 'extension1', 'icon' => null],
            ['code' => 'extension2', 'icon' => null],
        ],
    ];
    Http::fake(['https://api.tastyigniter.com/v2/items' => Http::response($expectedResponse)]);
    $updateManager = resolve(UpdateManager::class);

    $result = $updateManager->getInstalledItems('extensions');

    // The second call reads the cached items, which must still hold only extensions.
    expect($result)->toBeArray()
        ->and(array_unique(array_column($result, 'type')))->toBe(['extension'])
        ->and($updateManager->getInstalledItems('extensions'))->toBe($result)
        ->and(array_column($updateManager->getInstalledItems('themes'), 'name'))->toContain('test-installed-theme')
        ->and(array_column($updateManager->getInstalledItems(), 'name'))->toContain('extension1', 'test-installed-theme');
});

it('marks update as ignored', function() {
    $updateManager = new UpdateManager;

    $updateManager->markedAsIgnored('package1');

    expect($updateManager->getIgnoredUpdates())->toBe(['package1' => true]);
});

it('returns null if pre-install checks fail on assertIniSet', function() {
    $updateManager = resolve(UpdateManager::class);
    SystemHelper::shouldReceive('assertIniSet')->andReturn(false);
    expect($updateManager->preInstall())->toBeNull();
});

it('throws exception if pre-install checks fail on assertIniMaxExecutionTime', function() {
    $updateManager = resolve(UpdateManager::class);
    SystemHelper::shouldReceive('assertIniSet')->andReturn(true);
    SystemHelper::shouldReceive('assertIniMaxExecutionTime')->andReturn(true);
    SystemHelper::shouldReceive('assertIniMemoryLimit')->andReturn(false);
    expect(fn() => $updateManager->preInstall())->toThrow(ApplicationException::class);
});

it('throws exception if pre-install checks fail on assertIniMemoryLimit', function() {
    $updateManager = resolve(UpdateManager::class);
    SystemHelper::shouldReceive('assertIniSet')->andReturn(true);
    SystemHelper::shouldReceive('assertIniMaxExecutionTime')->andReturn(false);
    SystemHelper::shouldReceive('assertIniMemoryLimit')->andReturn(true);
    expect(fn() => $updateManager->preInstall())->toThrow(ApplicationException::class);
});

it('installs packages correctly', function() {
    Settings::setPref([
        'carte_key' => 'test-key',
        'carte_info' => [
            'name' => 'Test Site',
            'email' => 'test@example.com',
        ],
    ]);
    $composerManager = mock(ComposerManager::class);
    app()->instance(ComposerManager::class, $composerManager);
    $composerManager->shouldReceive('listInstalledPackages')->andReturn(collect([
        [
            'name' => 'test/extension',
            'type' => 'tastyigniter-package',
            'version' => '2.0.0',
            'extra' => [
                'tastyigniter-extension' => [
                    'code' => 'test.extension',
                    'description' => 'Test extension description',
                    'icon' => 'fa-icon',
                    'author' => 'Sam',
                    'tags' => [],
                ],
            ],
        ],
        [
            'name' => 'test/theme',
            'type' => 'tastyigniter-theme',
            'version' => '2.0.0',
            'extra' => [
                'tastyigniter-theme' => [
                    'code' => 'test.theme',
                    'description' => 'Test theme description',
                    'icon' => 'fa-icon',
                    'author' => 'Sam',
                    'tags' => [],
                ],
            ],
        ],
    ]));
    $composerManager->shouldReceive('install')->once();
    $composerManager->shouldReceive('assertSchema')->once();
    $composerManager->shouldReceive('addMarketplaceAuth')->once()->with('test@example.com', 'test-key');

    $updateManager = resolve(UpdateManager::class);
    $installed = $updateManager->install([
        PackageInfo::fromArray([
            'code' => 'test.extension',
            'package' => 'test/extension',
            'type' => 'extension',
            'name' => 'Test Package',
            'version' => '2.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
        PackageInfo::fromArray([
            'code' => 'test.theme',
            'package' => 'test/theme',
            'type' => 'theme',
            'name' => 'Test Package',
            'version' => '1.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
    ]);

    expect($updateManager->getLogs()[0])->toContain('Test Package (1.0.0 => 2.0.0)')
        ->and($installed)->toBeArray();
});

it('completes installation correctly', function() {
    Http::fake(['https://api.tastyigniter.com/v2/core/installed' => Http::response([])]);
    app()->instance(ExtensionManager::class, $extensionManager = mock(ExtensionManager::class));
    app()->instance(ThemeManager::class, $themeManager = mock(ThemeManager::class));
    app()->instance(HubManager::class, $hubManager = mock(HubManager::class));
    $extensionManager->shouldReceive('installExtension')->with('test.extension', '2.0.0')->once();
    $themeManager->shouldReceive('installTheme')->with('test.theme', '2.0.0')->once();
    $hubManager->shouldReceive('applyInstalledItems')->once();
    $requirements = [
        PackageInfo::fromArray([
            'code' => 'test.core',
            'package' => 'test/core',
            'type' => 'core',
            'name' => 'Test Package',
            'version' => '2.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
        PackageInfo::fromArray([
            'code' => 'test.extension',
            'package' => 'test/extension',
            'type' => 'extension',
            'name' => 'Test Package',
            'version' => '2.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
        PackageInfo::fromArray([
            'code' => 'test.theme',
            'package' => 'test/theme',
            'type' => 'theme',
            'name' => 'Test Package',
            'version' => '2.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
    ];

    app()->instance(WorkerReloader::class, $reloader = mock(WorkerReloader::class));
    $reloader->shouldReceive('requestReload')->atLeast()->once();

    $updateManager = resolve(UpdateManager::class);
    $updateManager->completeInstall($requirements);
});

it('throws exception when completing installation with invalid package type', function() {
    $updateManager = resolve(UpdateManager::class);
    $requirements = [
        PackageInfo::fromArray([
            'code' => 'test.core',
            'package' => 'test/core',
            'type' => 'invalid',
            'name' => 'Test Package',
            'version' => '2.0.0',
            'author' => 'Sam',
            'description' => 'Test package description',
            'icon' => 'fa-icon',
            'installedVersion' => '1.0.0',
            'publishedAt' => '2021-01-01 00:00:00',
            'tags' => [],
            'hash' => 'hash',
            'updatedAt' => '2021-01-01 00:00:00',
        ]),
    ];

    app()->instance(WorkerReloader::class, $reloader = mock(WorkerReloader::class));
    $reloader->shouldReceive('requestReload')->once();

    expect(fn() => $updateManager->completeInstall($requirements))->toThrow(UnexpectedValueException::class);
});

it('completes installation in a new artisan process and collects its output', function() {
    Process::fake([
        '*' => Process::result(output: "Migrating extension\nInstalled test.extension\n"),
    ]);

    $packageInfo = PackageInfo::fromArray([
        'code' => 'test.extension',
        'package' => 'test/extension',
        'type' => 'extension',
        'name' => 'Test Extension',
        'version' => '2.0.0',
    ]);

    $updateManager = resolve(UpdateManager::class);
    $updateManager->completeInstallInNewProcess([$packageInfo]);

    Process::assertRan(function(PendingProcess $process) use ($packageInfo): bool {
        $command = $process->command;

        return is_array($command)
            && $command[1] === base_path('artisan')
            && $command[2] === 'igniter:update-complete'
            && $command[3] === '--packages='.json_encode([$packageInfo->toArray()])
            && $process->path === base_path()
            && $process->timeout === null;
    });

    expect($updateManager->getLogs())->toBe(['Migrating extension', 'Installed test.extension']);
});

it('throws exception when completing installation in a new process fails', function() {
    Process::fake([
        '*' => Process::result(errorOutput: 'Migration failed', exitCode: 1),
    ]);

    $updateManager = resolve(UpdateManager::class);

    expect(fn() => $updateManager->completeInstallInNewProcess([]))->toThrow(ProcessFailedException::class);
});

it('finds migrations that have not been run for enabled extensions', function() {
    [$updateManager, $pendingName] = pendingMigrationsSetup();

    expect($updateManager->hasPendingMigrations())->toBeTrue()
        ->and($updateManager->getPendingMigrations())->toBe(['test.pending' => [$pendingName]]);
});

it('does not report migrations that have already been run', function() {
    [$updateManager, $pendingName] = pendingMigrationsSetup();
    DB::table('migrations')->insert(['migration' => $pendingName, 'batch' => 99]);

    expect($updateManager->getPendingMigrations())->toBe([])
        ->and($updateManager->hasPendingMigrations())->toBeFalse();
});

it('ignores pending migrations of disabled extensions', function() {
    [$updateManager,] = pendingMigrationsSetup();
    Igniter::loadMigrationsFrom(dirname(__DIR__, 3).'/resources/migrations/pending', 'test.disabled');

    expect($updateManager->getPendingMigrations())->toHaveKeys(['test.pending'])
        ->not->toHaveKey('test.disabled');
});

it('caches the pending migrations scan', function() {
    [$updateManager, $pendingName] = pendingMigrationsSetup();

    $updateManager->getPendingMigrations();

    expect(Cache::has(UpdateManager::PENDING_MIGRATIONS_CACHE_KEY))->toBeTrue();

    // A migration recorded behind the cache's back is not seen until the cache is cleared
    DB::table('migrations')->insert(['migration' => $pendingName, 'batch' => 99]);
    expect((new UpdateManager)->hasPendingMigrations())->toBeTrue();

    $updateManager->clearPendingMigrationsCache();
    expect(Cache::has(UpdateManager::PENDING_MIGRATIONS_CACHE_KEY))->toBeFalse()
        ->and($updateManager->hasPendingMigrations())->toBeFalse();
});

it('clears the pending migrations cache when migrations end', function() {
    [$updateManager,] = pendingMigrationsSetup();

    $updateManager->getPendingMigrations();
    expect(Cache::has(UpdateManager::PENDING_MIGRATIONS_CACHE_KEY))->toBeTrue();

    event(new MigrationsEnded('up'));

    expect(Cache::has(UpdateManager::PENDING_MIGRATIONS_CACHE_KEY))->toBeFalse();
});

function mockRequestUpdateItems(mixed $releaseNotesResponse = null): void
{
    Http::fake([
        'https://api.tastyigniter.com/v2/core/release-notes' => $releaseNotesResponse ?? Http::response(['data' => []]),
    ]);
    Settings::setPref([
        'carte_key' => 'test-key',
        'carte_info' => [
            'name' => 'Test Site',
            'email' => 'test@example.com',
        ],
    ]);
    setting()->set('ignored_updates', ['igniter.ignored' => true]);
    Cache::flush();
    Cache::shouldReceive('get')->with('hub_updates')->andReturn(null);
    Cache::shouldReceive('put')->once();

    $composerManager = mock(ComposerManager::class);
    app()->instance(ComposerManager::class, $composerManager);
    $composerManager->shouldReceive('listInstalledPackages')->andReturn(collect([
        [
            'name' => 'tastyigniter/core',
            'type' => 'core',
            'version' => '1.0.0',
        ],
        [
            'name' => 'tastyigniter/ignored-extension',
            'type' => 'tastyigniter-package',
            'version' => '1.0.0',
            'extra' => [
                'tastyigniter-extension' => [
                    'code' => 'igniter.ignored',
                    'description' => 'Test extension description',
                    'icon' => 'fa-icon',
                    'author' => 'Sam',
                    'tags' => [],
                ],
            ],
        ],
        [
            'name' => 'tastyigniter/test-extension',
            'type' => 'tastyigniter-package',
            'version' => '1.0.0',
            'extra' => [
                'tastyigniter-extension' => [
                    'code' => 'igniter.test',
                    'description' => 'Test extension description',
                    'icon' => 'fa-icon',
                    'author' => 'Sam',
                    'tags' => [],
                ],
            ],
        ],
    ]));
    $composerManager->shouldReceive('assertSchema')->once();
    $composerManager->shouldReceive('addMarketplaceAuth')->once()->with('test@example.com', 'test-key');
    $composerManager->shouldReceive('outdated')->once()->andReturnUsing(function($callback): true {
        $callback('out', json_encode(['installed' => [
            [
                'name' => 'tastyigniter/core',
                'version' => '1.0.0',
                'latest' => '1.1.0',
                'latest-status' => 'update-available',
            ],
            [
                'name' => 'tastyigniter/test-extension',
                'version' => '1.0.0',
                'latest' => '1.1.0',
                'latest-status' => 'update-available',
            ],
            [
                'name' => 'tastyigniter/ignored-extension',
                'version' => '1.0.0',
                'latest' => '1.1.0',
                'latest-status' => 'update-available',
            ],
        ]]));

        $callback('err', 'Composer running...');

        return true;
    });
}

function mockInstalledItems(): void
{
    Extension::create(['name' => 'extension1', 'version' => '1.0.0']);
    Theme::factory()->create(['code' => 'theme1', 'name' => 'Theme', 'version' => '1.0.0', 'data' => []]);
    $expectedResponse = [
        'data' => [
            ['code' => 'extension1', 'icon' => null],
            ['code' => 'extension2', 'icon' => null],
        ],
    ];
    Http::fake(['https://api.tastyigniter.com/v2/items' => Http::response($expectedResponse)]);
}

function pendingMigrationsSetup(): array
{
    Igniter::loadMigrationsFrom(dirname(__DIR__, 3).'/resources/migrations/pending', 'test.pending');
    $pendingName = 'test.pending::2026_01_01_000000_create_pending_test_table';

    $extensionManager = mock(ExtensionManager::class);
    $extensionManager->shouldReceive('isDisabled')->andReturnUsing(fn(string $code): bool => $code === 'test.disabled');
    app()->instance(ExtensionManager::class, $extensionManager);

    $updateManager = new UpdateManager;
    $updateManager->clearPendingMigrationsCache();

    return [$updateManager, $pendingName];
};

it('returns no pending migrations when the migrations table does not exist', function() {
    $migrator = mock(Migrator::class);
    $migrator->shouldReceive('repositoryExists')->andReturnFalse();
    app()->instance('migrator', $migrator);
    app()->instance(Migrator::class, $migrator);

    $updateManager = new UpdateManager;
    $updateManager->clearPendingMigrationsCache();

    expect($updateManager->getPendingMigrations())->toBe([]);

    $updateManager->clearPendingMigrationsCache();
});

it('does not sync carte licence when carte key is missing', function() {
    config(['igniter-system.carteKey' => null]);
    Settings::setPref(['carte_key' => '', 'carte_info' => ['id' => 1]]);
    Http::fake();

    resolve(UpdateManager::class)->syncCarteLicence();

    Http::assertNothingSent();
    expect(params('carte_info'))->toBe(['id' => 1]);
});

it('validates carte key format', function(mixed $key, bool $valid) {
    expect(UpdateManager::isValidCarteKey($key))->toBe($valid);
})->with([
    'hex key' => [str_repeat('a1', 20), true],
    'dashes and underscores' => ['carte_key-123', true],
    'newline' => ["validkey123\nAPP_DEBUG=true", false],
    'backreference' => ['validkey$1', false],
    'space' => ['valid key 123', false],
    'too short' => ['short', false],
    'too long' => [str_repeat('a', 129), false],
    'trailing newline' => ["validkey123\n", false],
    'not a string' => [['validkey123'], false],
]);

it('does not write an invalid carte key to the env file', function() {
    $basePath = sys_get_temp_dir().'/igniter-carte-'.uniqid();
    mkdir($basePath);
    file_put_contents($basePath.'/.env', "APP_DEBUG=false\nIGNITER_CARTE_KEY=\n");
    app()->setBasePath($basePath);
    Http::fake();

    expect(fn() => resolve(UpdateManager::class)->applyCarte("validkey123\nAPP_DEBUG=true"))
        ->toThrow(SystemException::class, lang('igniter::system.updates.alert_invalid_carte_key'));

    expect(file_get_contents($basePath.'/.env'))->toBe("APP_DEBUG=false\nIGNITER_CARTE_KEY=\n")
        ->and(setting()->getPref('carte_key'))->toBeNull();
    Http::assertNothingSent();
});

it('does not persist a carte key rejected by the marketplace', function() {
    $basePath = sys_get_temp_dir().'/igniter-carte-'.uniqid();
    mkdir($basePath);
    file_put_contents($basePath.'/.env', "IGNITER_CARTE_KEY=old-key-123\n");
    app()->setBasePath($basePath);
    config(['igniter-system.carteKey' => 'old-key-123']);
    Http::fake(['https://api.tastyigniter.com/v2/site/detail' => Http::response(['message' => 'Invalid carte key'], 401)]);

    expect(fn() => resolve(UpdateManager::class)->applyCarte('rejected-key-123'))
        ->toThrow(SystemException::class, 'Invalid carte key');

    expect(file_get_contents($basePath.'/.env'))->toBe("IGNITER_CARTE_KEY=old-key-123\n")
        ->and(config('igniter-system.carteKey'))->toBe('old-key-123')
        ->and(setting()->getPref('carte_key'))->toBeNull();
    Http::assertSent(fn($request): bool => $request->hasHeader('Authorization', 'Bearer rejected-key-123'));
});

it('writes the carte key to the env file after the marketplace accepts it', function() {
    $basePath = sys_get_temp_dir().'/igniter-carte-'.uniqid();
    mkdir($basePath);
    file_put_contents($basePath.'/.env', "IGNITER_CARTE_KEY=\nAPP_DEBUG=false\n");
    app()->setBasePath($basePath);
    config(['igniter-system.carteKey' => null]);
    Http::fake(['https://api.tastyigniter.com/v2/site/detail' => Http::response(['data' => ['id' => 1]])]);

    $previousEnv = getenv('IGNITER_CARTE_KEY');
    resolve(UpdateManager::class)->applyCarte('accepted-key-123');
    putenv($previousEnv === false ? 'IGNITER_CARTE_KEY' : 'IGNITER_CARTE_KEY='.$previousEnv);

    expect(file_get_contents($basePath.'/.env'))->toBe("IGNITER_CARTE_KEY=accepted-key-123\nAPP_DEBUG=false\n")
        ->and(setting()->getPref('carte_key'))->toBe('accepted-key-123');
    Http::assertSent(fn($request): bool => $request->hasHeader('Authorization', 'Bearer accepted-key-123'));
});
