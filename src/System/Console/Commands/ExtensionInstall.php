<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\PackageInfo;
use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Description('Install an extension from the TastyIgniter marketplace.')]
#[Signature('igniter:extension-install
    {name : The name of the extension. Eg: IgniterLab.Demo}')]
class ExtensionInstall extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $extensionName = $this->argument('name');
        $updateManager = resolve(UpdateManager::class)->setLogsOutput($this->output);

        $itemDetail = rescue(fn() => $updateManager->requestItemDetail([
            'name' => $extensionName,
            'type' => 'extension',
        ]), fn() => null, false) ?? [];

        if (!$itemDetail || !array_has($itemDetail, 'package') || array_get($itemDetail, 'code') !== $extensionName) {
            $this->output->writeln(sprintf('<info>Extension %s not found</info>', $extensionName));

            return;
        }

        try {
            $this->output->writeln(sprintf('<info>Installing %s extension</info>', $extensionName));

            $packageInfo = PackageInfo::fromArray($itemDetail);
            $packages = $updateManager->install([$packageInfo], $this->output);
            $updateManager->completeInstall($packages);
            $updateManager->migrateExtension($packageInfo->code);
        } catch (Throwable $throwable) {
            $this->output->writeln($throwable->getMessage());
        }
    }
}
