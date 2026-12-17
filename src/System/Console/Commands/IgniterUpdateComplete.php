<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\PackageInfo;
use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Hidden;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Completes an install or update after composer has modified the vendor directory.
 * Runs in a fresh PHP process so that it boots against the updated vendor tree,
 * rather than the classes already loaded by the process that ran composer.
 */
#[Hidden]
#[Description('Completes the installation of updated packages and runs migrations.')]
#[Signature('igniter:update-complete
    {--packages=[] : JSON encoded list of installed packages to complete.}')]
class IgniterUpdateComplete extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            $packages = json_decode((string)$this->option('packages'), true, 512, JSON_THROW_ON_ERROR);

            $packages = collect(is_array($packages) ? $packages : [])
                ->map(fn(array $package): PackageInfo => PackageInfo::fromArray($package))
                ->all();

            $updateManager = resolve(UpdateManager::class)->setLogsOutput($this->output);
            $updateManager->completeInstall($packages);
            $updateManager->migrate();
        } catch (Throwable $throwable) {
            $this->output->writeln($throwable->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
