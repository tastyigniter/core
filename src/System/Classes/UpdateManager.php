<?php

declare(strict_types=1);

namespace Igniter\System\Classes;

use Closure;
use Facades\Igniter\System\Helpers\SystemHelper;
use Igniter\Flame\Composer\Manager as ComposerManager;
use Igniter\Flame\Database\Migrations\DatabaseMigrationRepository;
use Igniter\Flame\Database\Migrations\Migrator;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Flame\Support\RequestCache;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Models\Theme;
use Igniter\System\Database\Seeds\DatabaseSeeder;
use Igniter\System\Models\Extension;
use Igniter\System\Models\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use UnexpectedValueException;

use function Illuminate\Support\php_binary;

/**
 * TastyIgniter Updates Manager Class
 */
class UpdateManager
{
    protected array $logs = [];

    protected ?OutputInterface $logsOutput = null;

    protected array $installedItems = [];

    protected ThemeManager $themeManager;

    protected HubManager $hubManager;

    protected ExtensionManager $extensionManager;

    protected ComposerManager $composerManager;

    protected Migrator $migrator;

    protected DatabaseMigrationRepository $repository;

    protected bool $disableCoreUpdates = false;

    /** Marketplace carte keys are opaque tokens: letters, digits, dashes and underscores only. */
    public const string CARTE_KEY_PATTERN = '/^[A-Za-z0-9_-]{8,128}$/D';

    public const string PENDING_MIGRATIONS_CACHE_KEY = 'igniter.system.pendingMigrations';

    /** RequestCache key of a carte key being checked with the marketplace, see applyCarte(). */
    protected const string CARTE_KEY_CANDIDATE = 'updateManager.carteKeyCandidate';

    protected ?array $pendingMigrations = null;

    public function __construct()
    {
        $this->disableCoreUpdates = config('igniter-system.disableCoreUpdates', false);
        $this->bindContainerObjects();
    }

    public function bindContainerObjects(): void
    {
        $this->hubManager = resolve(HubManager::class);
        $this->themeManager = resolve(ThemeManager::class);
        $this->extensionManager = resolve(ExtensionManager::class);
        $this->composerManager = resolve(ComposerManager::class);

        $this->migrator = resolve(Migrator::class);
        $this->repository = resolve(DatabaseMigrationRepository::class);
    }

    /**
     * Set the output implementation that should be used by the console.
     */
    public function setLogsOutput(OutputInterface $output): static
    {
        $this->logsOutput = $output;
        $this->migrator->setOutput($output);

        return $this;
    }

    public function log(string $message): static
    {
        if (!is_null($this->logsOutput)) {
            $this->logsOutput->writeln($message);
        }

        $this->logs[] = $message;

        return $this;
    }

    public function resetLogs(): static
    {
        $this->logs = [];

        return $this;
    }

    public function getLogs(): array
    {
        return $this->logs;
    }

    //
    //
    //

    public function down(?string $database = null): static
    {
        $this->migrator->usingConnection($database, function() {
            if (!$this->migrator->repositoryExists()) {
                return $this->log('<error>Migration table not found.</error>');
            }

            // Rollback extensions
            foreach (array_keys(Igniter::migrationPath()) as $code) {
                $this->purgeExtension($code);
            }

            if (!is_null($this->logsOutput)) {
                $this->migrator->setOutput($this->logsOutput);
            }

            foreach (array_reverse(Igniter::coreMigrationPath(), true) as $group => $path) {
                $this->log(sprintf('<info>Rolling back %s</info>', $group));

                $this->migrator->resetAll([$group => $path]);

                $this->log(sprintf('<info>Rolled back %s</info>', $group));
            }
        });

        return $this;
    }

    public function migrate(?string $database = null): static
    {
        $this->migrator->usingConnection($database, function() {
            if (!is_null($this->logsOutput)) {
                $this->migrator->setOutput($this->logsOutput);
            }

            $this->migrator->runGroup(Igniter::coreMigrationPath());

            Model::unguarded(function() {
                resolve(DatabaseSeeder::class)->__invoke();
            });

            $this->migrator->runGroup($this->sortMigrationPathsByDependencies(Igniter::migrationPath()));
        });

        $this->clearPendingMigrationsCache();

        return $this;
    }

    protected function sortMigrationPathsByDependencies(array $paths): array
    {
        $packages = $this->composerManager->listInstalledPackages();
        $codesByPackageName = $packages
            ->mapWithKeys(fn(array $package, $code): array => [strtolower((string)array_get($package, 'name')) => $code])
            ->all();

        $dependencies = [];
        foreach (array_keys($paths) as $group) {
            $package = $packages->get($group, []);
            $required = array_merge(
                array_map(fn(int|string $name): mixed => $codesByPackageName[strtolower((string)$name)] ?? null, array_keys(array_get($package, 'require', []))),
                (array)array_get($package, 'extra.tastyigniter-extension.require', []),
            );

            $dependencies[$group] = array_values(array_filter(
                array_unique($required),
                fn($code): bool => is_string($code) && $code !== $group && array_key_exists($code, $paths),
            ));
        }

        $sorted = [];
        $visit = function(string $group, array $visiting) use (&$visit, &$sorted, $dependencies, $paths): void {
            if (array_key_exists($group, $sorted) || in_array($group, $visiting, true)) {
                return;
            }

            foreach ($dependencies[$group] as $dependency) {
                $visit($dependency, [...$visiting, $group]);
            }

            $sorted[$group] = $paths[$group];
        };

        foreach (array_keys($paths) as $group) {
            $visit((string)$group, []);
        }

        return $sorted;
    }

    public function migrateExtension(string $name): static
    {
        if (!array_has(Igniter::migrationPath(), $name)) {
            return $this->log('<error>Unable to find migrations for:</error> '.$name);
        }

        $this->log(sprintf('<info>Migrating extension %s</info>', $name));

        if (!is_null($this->logsOutput)) {
            $this->migrator->setOutput($this->logsOutput);
        }

        $this->migrator->runGroup(array_only(Igniter::migrationPath(), $name));

        $this->clearPendingMigrationsCache();

        return $this;
    }

    /**
     * Returns migrations that have not been run, keyed by group (core module or extension code).
     * Disabled extensions are left out. The scan is cached briefly and cleared after migrations run.
     */
    public function getPendingMigrations(): array
    {
        $this->pendingMigrations ??= rescue(
            fn() => Cache::remember(self::PENDING_MIGRATIONS_CACHE_KEY, now()->addMinutes(10), fn(): array => $this->findPendingMigrations()),
            [],
            false,
        );

        return array_filter(
            $this->pendingMigrations,
            fn(string $group): bool => array_key_exists($group, Igniter::coreMigrationPath()) || !$this->extensionManager->isDisabled($group),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function hasPendingMigrations(): bool
    {
        return $this->getPendingMigrations() !== [];
    }

    public function clearPendingMigrationsCache(): void
    {
        $this->pendingMigrations = null;

        Cache::forget(self::PENDING_MIGRATIONS_CACHE_KEY);
    }

    protected function findPendingMigrations(): array
    {
        if (!$this->migrator->repositoryExists()) {
            return [];
        }

        $group = $this->repository->getGroup();
        $this->repository->setGroup(null);
        $ran = array_flip($this->repository->getRan());
        $this->repository->setGroup($group);

        $pending = [];
        foreach (Igniter::coreMigrationPath() + Igniter::migrationPath() as $group => $paths) {
            foreach ((array)$paths as $path) {
                foreach (File::glob(rtrim((string)$path, '/').'/*_*.php') ?: [] as $file) {
                    $name = $group.'::'.basename((string)$file, '.php');
                    if (!isset($ran[$name])) {
                        $pending[$group][] = $name;
                    }
                }
            }
        }

        return $pending;
    }

    public function purgeExtension(string $name): static
    {
        if (!array_has(Igniter::migrationPath(), $name)) {
            return $this->log('<error>Unable to find migrations for:</error> '.$name);
        }

        $this->log(sprintf('<info>Purging extension %s</info>', $name));

        if (!is_null($this->logsOutput)) {
            $this->migrator->setOutput($this->logsOutput);
        }

        $this->migrator->resetAll(array_only(Igniter::migrationPath(), $name));

        return $this;
    }

    public function rollbackExtension(string $name, array $options = []): static
    {
        if (!array_has(Igniter::migrationPath(), $name)) {
            return $this->log('<error>Unable to find migrations for:</error> '.$name);
        }

        $this->log(sprintf('<info>Rolling back extension %s</info>', $name));

        if (!is_null($this->logsOutput)) {
            $this->migrator->setOutput($this->logsOutput);
        }

        $this->migrator->rollbackAll(array_only(Igniter::migrationPath(), $name), $options);

        return $this;
    }

    //
    //
    //

    public function isLastCheckDue(): bool
    {
        $response = $this->requestUpdateList();

        return !isset($response['last_check']) || strtotime('-7 day') < strtotime((string)$response['last_check']);
    }

    public function getCarteInfo(): ?array
    {
        return params('carte_info');
    }

    public function hasValidCarte(): bool
    {
        return !empty(static::getCarteKey()) && !empty(params('carte_info'));
    }

    /**
     * The carte key in use. setCarte() and clearCarte() store it in the settings (and the .env
     * file), and it is read from there on every call: config and the environment keep the value
     * read when the application booted, which long-running workers such as Octane keep until
     * they restart. The IGNITER_CARTE_KEY config value is used when no key has been stored.
     */
    public static function getCarteKey(): string
    {
        $cache = RequestCache::instance();
        if ($cache->has(self::CARTE_KEY_CANDIDATE)) {
            return (string)$cache->get(self::CARTE_KEY_CANDIDATE);
        }

        $prefs = resolve(Settings::class)->getFieldValues('prefs');
        if (array_key_exists('carte_key', $prefs)) {
            return (string)$prefs['carte_key'];
        }

        return (string)config('igniter-system.carteKey');
    }

    public function hasLicenceWarning(?array $carteInfo = null): bool
    {
        $alertCode = array_get(array_get($carteInfo ?? $this->getCarteInfo() ?? [], 'licence'), 'alert.code');

        return filled($alertCode) && $alertCode !== 'installation_bound';
    }

    public function syncCarteLicence(): void
    {
        $key = static::getCarteKey();
        $info = $this->getCarteInfo();

        if (blank($key) || blank($info)) {
            return;
        }

        $result = $this->hubManager->getSiteDetail();

        $this->setCarte($key, $this->mergeCarteInfoFromResponse($info, $result));
    }

    public static function isValidCarteKey(mixed $key): bool
    {
        return is_string($key) && preg_match(self::CARTE_KEY_PATTERN, $key) === 1;
    }

    public function applyCarte(string $key): array
    {
        throw_unless(static::isValidCarteKey($key), new SystemException(
            lang('igniter::system.updates.alert_invalid_carte_key'),
        ));

        // Use the key for this request only until the marketplace has accepted it,
        // so an invalid key is never persisted to the .env file or settings.
        $cache = RequestCache::instance();
        $cache->put(self::CARTE_KEY_CANDIDATE, $key);

        try {
            $result = $this->hubManager->getSiteDetail();
        } finally {
            $cache->forget(self::CARTE_KEY_CANDIDATE);
        }

        $info = $this->mergeCarteInfoFromResponse([], $result);

        $this->setCarte($key, $info);

        return $info;
    }

    protected function mergeCarteInfoFromResponse(array $info, array $result): array
    {
        if (isset($result['data']) && is_array($result['data'])) {
            $info = array_merge($info, $result['data']);
        }

        $info['licence'] = array_get($result, 'meta.licence');

        return $info;
    }

    public function setCarte(string $key, ?array $info = null): void
    {
        SystemHelper::replaceInEnv('IGNITER_CARTE_KEY=', 'IGNITER_CARTE_KEY='.$key);
        setting()->setPref([
            'carte_key' => $key,
            'carte_info' => $info,
        ]);
    }

    public function clearCarte(): void
    {
        SystemHelper::replaceInEnv('IGNITER_CARTE_KEY=', 'IGNITER_CARTE_KEY=');
        setting()->setPref([
            'carte_key' => null,
            'carte_info' => null,
        ]);
    }

    public function requestUpdateList(bool $force = false): array
    {
        $installedItems = $this->composerManager->listInstalledPackages()->keyBy('name');

        $result = $this->fetchOutdatedItems($force);
        $releaseNotes = array_get($result, 'release_notes', []);
        $releaseNotesFailed = (bool)array_get($result, 'release_notes_failed', false);

        [$ignoredItems, $items] = collect(array_get($result, 'items', []))
            ->filter(fn($package): bool => $installedItems->has($package['name']) && $package['latest-status'] !== 'up-to-date')
            ->map(function(array $package) use ($installedItems, $releaseNotes, $releaseNotesFailed): PackageInfo {
                $installedPackageInfo = $installedItems->get($package['name']);
                $packageManifest = $package['name'] === PackageInfo::CORE
                    ? PackageInfo::CORE_MANIFEST
                    : array_get($installedPackageInfo, 'extra.tastyigniter-package',
                        array_get($installedPackageInfo, 'extra.tastyigniter-extension',
                            array_get($installedPackageInfo, 'extra.tastyigniter-theme', [])));
                $installedPackageInfo['package'] = $package['name'];
                $installedPackageInfo['version'] = $package['latest'];
                $installedPackageInfo['installedVersion'] = $package['version'];
                $installedPackageInfo = array_merge($installedPackageInfo, $packageManifest);
                $installedPackageInfo['tags'] = ['data' => array_get($releaseNotes, $package['name'], [])];
                $installedPackageInfo['changeLogUnavailable'] = $releaseNotesFailed;

                return PackageInfo::fromArray($installedPackageInfo);
            })
            ->filter(fn(PackageInfo $packageInfo): bool => !$packageInfo->isCore() || !$this->disableCoreUpdates)
            ->sortBy(fn(PackageInfo $packageInfo) => starts_with($packageInfo->package, 'tastyigniter/') ? 0 : 1)
            ->partition(fn(PackageInfo $packageInfo): bool => $this->isMarkedAsIgnored($packageInfo->code));

        $result['count'] = $items->count();
        $result['items'] = $items->values();
        $result['ignoredItems'] = $ignoredItems->values();

        return $result;
    }

    public function getInstalledItems(?string $type = null): array
    {
        if (!$this->installedItems) {
            $installedItems = [];

            $extensionVersions = Extension::pluck('version', 'name');
            foreach ($extensionVersions as $code => $version) {
                $installedItems['extensions'][] = [
                    'name' => $code,
                    'ver' => $version,
                    'type' => 'extension',
                ];
            }

            $themeVersions = Theme::pluck('version', 'code');
            foreach ($themeVersions as $code => $version) {
                $installedItems['themes'][] = [
                    'name' => $code,
                    'ver' => $version,
                    'type' => 'theme',
                ];
            }

            // Kept grouped by type, so a later call for one type gets only that type.
            $this->installedItems = $installedItems;
        }

        if (!is_null($type)) {
            return $this->installedItems[$type] ?? [];
        }

        return array_collapse($this->installedItems);
    }

    public function requestItemDetail(array $params): array
    {
        return $this->hubManager->getItemDetail($params);
    }

    public function markedAsIgnored(string $code, bool $remove = false): void
    {
        $ignoredUpdates = $this->getIgnoredUpdates();

        array_set($ignoredUpdates, $code, !$remove);

        setting()->set('ignored_updates', array_filter($ignoredUpdates));
    }

    public function getIgnoredUpdates(): array
    {
        return array_dot(setting()->get('ignored_updates') ?? []);
    }

    public function isMarkedAsIgnored(string $code): bool
    {
        return array_get($this->getIgnoredUpdates(), $code, false);
    }

    protected function fetchOutdatedItems(bool $force = false): array
    {
        $cacheKey = 'hub_updates';
        if ($force || !$response = Cache::get($cacheKey)) {
            $this->composerManager->assertSchema();
            if ($this->hasValidCarte()) {
                $this->configureComposerAuth(array_get($this->getCarteInfo(), 'email', ''));
            }

            $composerLog = [];
            $this->composerManager->outdated(function($type, $line) use (&$outdatedItems, &$composerLog) {
                if ($type === 'out') {
                    $outdatedItems = json_decode($line, true);
                } else {
                    $composerLog[] = $line;
                }
            });

            logger()->info(implode(PHP_EOL, $composerLog));

            $response['items'] = array_get($outdatedItems, 'installed', []);
            $response = array_merge($response, $this->fetchReleaseNotes($response['items']));
            $response['last_checked_at'] = Carbon::now()->toDateTimeString();

            Cache::put($cacheKey, $response, now()->addHours(config('igniter-system.composerOutdatedCacheTTL', 6)));
        }

        return $response;
    }

    //
    //
    //

    /**
     * Fetch release notes for the outdated TastyIgniter packages from the hub.
     * A failure is remembered, so the update list can show the notes as unavailable.
     */
    protected function fetchReleaseNotes(array $outdatedItems): array
    {
        $installedPackageNames = $this->composerManager->listInstalledPackages()->pluck('name')->all();

        $items = collect($outdatedItems)
            ->filter(fn(array $package): bool => in_array($package['name'], $installedPackageNames, true)
                && array_get($package, 'latest-status') !== 'up-to-date'
                && filled(array_get($package, 'version'))
                && filled(array_get($package, 'latest')))
            ->map(fn(array $package): array => [
                'name' => $package['name'],
                'from' => $package['version'],
                'to' => $package['latest'],
            ])
            ->values()
            ->all();

        if ($items === []) {
            return ['release_notes' => [], 'release_notes_failed' => false];
        }

        try {
            $releaseNotes = collect(array_get($this->hubManager->listReleaseNotes($items), 'data', []))
                ->mapWithKeys(fn(array $item): array => [$item['name'] => array_get($item, 'tags', [])])
                ->all();

            return ['release_notes' => $releaseNotes, 'release_notes_failed' => false];
        } catch (Throwable $throwable) {
            logger()->error('Failed to fetch release notes: '.$throwable->getMessage());

            return ['release_notes' => [], 'release_notes_failed' => true];
        }
    }

    public function preInstall(): void
    {
        if (!SystemHelper::assertIniSet()) {
            $this->log(lang('igniter::system.updates.progress_preinstall_ok'));

            return;
        }

        $hasErrors = false;
        $errorMessage = "Please fix the following in your php.ini file before proceeding:\n\n";
        if (SystemHelper::assertIniMaxExecutionTime(120)) {
            $errorMessage .= "max_execution_time should be at least 120.\n";
            $hasErrors = true;
        }

        if (SystemHelper::assertIniMemoryLimit(1024 * 1024 * 256)) {
            $errorMessage .= "memory_limit should be at least 256M.\n";
            $hasErrors = true;
        }

        $errorMessage .= "\n".'<a href="https://tastyigniter.com/support/articles/php-ini" target="_blank">Learn how</a>';

        throw_if($hasErrors, new ApplicationException($errorMessage));
    }

    public function install(array $packages, Closure|OutputInterface|null $output = null): array
    {
        $packages = collect($packages);
        $packageNames = $packages->map(fn(PackageInfo $packageInfo) => $packageInfo->package)->all();

        $this->composerManager->assertSchema();
        if ($this->hasValidCarte()) {
            $this->configureComposerAuth(array_get($this->getCarteInfo(), 'email'));
        }

        $this->composerManager->install($packageNames, $output);

        return collect($this->composerManager->listInstalledPackages(fresh: true))
            ->filter(fn(array $package): bool => in_array($package['name'], $packageNames))
            ->map(function(array $package) use ($packages) {
                $packageInfo = $packages->firstWhere(fn(PackageInfo $packageInfo) => $packageInfo->package === $package['name']);
                if ($packageInfo->version !== $package['version']) {
                    return null;
                }

                $this->log(sprintf(lang('igniter::system.updates.progress_install_version'),
                    $packageInfo->name, $packageInfo->installedVersion, $package['version'],
                ));

                return $packageInfo;
            })
            ->filter()
            ->all();
    }

    public function completeInstall(array $packages): void
    {
        // Asked for first: the package files have changed, even if a migration below fails
        if (!empty($packages)) {
            resolve(WorkerReloader::class)->requestReload();
        }

        collect($packages)->each(function(PackageInfo $packageInfo) {
            match ($packageInfo->type) {
                'core' => $this->migrate(),
                'extension' => $this->extensionManager->installExtension($packageInfo->code, $packageInfo->version),
                'theme' => $this->themeManager->installTheme($packageInfo->code, $packageInfo->version),
                default => throw new UnexpectedValueException(sprintf('Unknown package type: %s', $packageInfo->type)),
            };
        });

        if (!empty($packages)) {
            rescue(function() use ($packages) {
                $this->hubManager->applyInstalledItems(collect($packages)
                    ->map(fn(PackageInfo $packageInfo) => [
                        'name' => $packageInfo->package,
                        'type' => $packageInfo->type,
                        'ver' => $packageInfo->version,
                    ])
                    ->all());
            });
        }
    }

    /**
     * Complete the install and run migrations in a fresh PHP process. Composer has just
     * modified the vendor directory, so the current process may hold stale classes.
     */
    public function completeInstallInNewProcess(array $packages): void
    {
        $command = [
            php_binary(),
            base_path('artisan'),
            'igniter:update-complete',
            '--packages='.json_encode(
                collect($packages)->map(fn(PackageInfo $packageInfo): array => $packageInfo->toArray())->values()->all(),
                JSON_THROW_ON_ERROR,
            ),
            '--no-interaction',
            '--no-ansi',
        ];

        $result = Process::path(base_path())->forever()->run($command);

        foreach (preg_split('/\R/', $result->output()) ?: [] as $line) {
            if (($line = rtrim($line)) !== '') {
                $this->log($line);
            }
        }

        $result->throw();
    }

    protected function configureComposerAuth(?string $carteUsername = null): void
    {
        $this->composerManager->addMarketplaceAuth(
            $carteUsername,
            static::getCarteKey(),
        );
    }
}
