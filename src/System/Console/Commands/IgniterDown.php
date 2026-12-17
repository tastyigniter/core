<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

#[Description('Destroys all database tables for TastyIgniter and all extensions.')]
#[Signature('igniter:down
    {--database= : The database connection to use}
    {--force : Force the operation to run.}')]
class IgniterDown extends Command
{
    use ConfirmableTrait;

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        if (!$this->confirmToProceed('This will DESTROY all database tables.', fn(): true => true)) {
            return;
        }

        $manager = resolve(UpdateManager::class);
        $manager->setLogsOutput($this->output);
        $manager->down($this->option('database'));
    }
}
