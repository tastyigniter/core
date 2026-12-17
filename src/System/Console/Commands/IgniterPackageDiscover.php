<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\PackageManifest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Rebuild the cached addons manifest.')]
#[Signature('igniter:package-discover
    {--force : Force the operation to run.}')]
class IgniterPackageDiscover extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PackageManifest $manifest): void
    {
        if ($manifest->files->exists($manifest->manifestPath)) {
            $manifest->files->delete($manifest->manifestPath);
        }

        $this->components->info('Discovering addons');

        $manifest->build();

        collect($manifest->packages())
            ->keyBy('code')
            ->keys()
            ->each(fn($description) => $this->components->task($description))
            ->whenNotEmpty(fn() => $this->newLine());
    }
}
