<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\Flame\Database\Migrations\DatabaseMigrationRepository;
use Igniter\Flame\Filesystem\Filesystem;
use Igniter\System\Classes\UpdateManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Schema;

#[Description('Builds database tables for TastyIgniter and all extensions.')]
#[Signature('igniter:up
    {--database= : The database connection to use}
    {--force : Force the operation to run when in production}')]
class IgniterUp extends Command
{
    use ConfirmableTrait;

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        if (!$this->confirmToProceed()) {
            return;
        }

        /** @var DatabaseMigrationRepository $repository */
        $repository = resolve('migrator')->getRepository();
        $repository->prepareMigrationTable();

        $this->renameConflictingFoundationTables();

        $this->call('migrate', [
            '--force' => $this->option('force') ?: true,
            '--database' => $this->option('database'),
        ]);

        resolve(UpdateManager::class)
            ->setLogsOutput($this->output)
            ->migrate($this->option('database'));
    }

    protected function renameConflictingFoundationTables()
    {
        if (Schema::hasColumn('users', 'staff_id')) {
            $this->components->info('Renaming tastyigniter admin users table to admin_users');
            Schema::rename('users', 'admin_users');

            foreach ([
                'cache' => 'cache_bck',
                'failed_jobs' => 'failed_jobs_bck',
                'jobs' => 'jobs_bck',
                'job_batches' => 'job_batches_bck',
                'sessions' => 'sessions_bck',
            ] as $from => $to) {
                if (Schema::hasTable($from) && !Schema::hasTable($to)) {
                    $this->components->info(sprintf('Renaming table %s to %s', $from, $to));
                    Schema::rename($from, $to);
                }
            }
        }
    }
}
