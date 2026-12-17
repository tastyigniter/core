<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\PackageInfo;
use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Description('Install an theme from the TastyIgniter marketplace.')]
#[Signature('igniter:theme-install
    {name : The name of the theme. Eg: igniter-orange}')]
class ThemeInstall extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $themeName = $this->argument('name');
        $updateManager = resolve(UpdateManager::class)->setLogsOutput($this->output);

        $itemDetail = $updateManager->requestItemDetail([
            'name' => $themeName,
            'type' => 'theme',
        ]);

        if (!$itemDetail || !array_has($itemDetail, 'package') || array_get($itemDetail, 'code') !== $themeName) {
            $this->output->writeln(sprintf('<info>Theme %s not found</info>', $themeName));

            return;
        }

        try {
            $this->output->writeln(sprintf('<info>Installing %s theme</info>', $themeName));

            $packageInfo = PackageInfo::fromArray($itemDetail);
            $packages = $updateManager->install([$packageInfo], $this->output);
            $updateManager->completeInstall($packages);
            $updateManager->migrate();
        } catch (Throwable $throwable) {
            $this->output->writeln($throwable->getMessage());
        }
    }
}
