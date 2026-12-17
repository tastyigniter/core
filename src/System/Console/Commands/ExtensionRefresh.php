<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use InvalidArgumentException;

#[Description('Rollback and re-migrate an existing extension.')]
#[Signature('igniter:extension-refresh
    {name : The name of the extension. Eg: IgniterLab.Demo}
    {--pretend : Dump the SQL queries that would be run}
    {--step= : The number of migrations to be reverted}')]
class ExtensionRefresh extends Command
{
    use ConfirmableTrait;

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        if (!$this->confirmToProceed(callback: fn(): true => true)) {
            return;
        }

        $extensionName = $this->argument('name');
        $extensionManager = resolve(ExtensionManager::class);

        $extensionName = $extensionManager->getIdentifier(strtolower($extensionName));
        if (!$extensionManager->hasExtension($extensionName)) {
            throw new InvalidArgumentException(sprintf('Extension "%s" not found.', $extensionName));
        }

        $updateManager = resolve(UpdateManager::class)->setLogsOutput($this->output);

        if (($step = (int)$this->option('step')) !== 0) {
            $this->output->writeln(sprintf('<info>Rolling back extension %s...</info>', $extensionName));
            $updateManager->rollbackExtension($extensionName, [
                'pretend' => $this->option('pretend'),
                'step' => $step,
            ]);
        } else {
            $this->output->writeln(sprintf('<info>Purging extension %s...</info>', $extensionName));
            $updateManager->purgeExtension($extensionName);
            $updateManager->migrateExtension($extensionName);
        }
    }
}
