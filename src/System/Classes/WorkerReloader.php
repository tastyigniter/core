<?php

declare(strict_types=1);

namespace Igniter\System\Classes;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

use function Illuminate\Support\php_binary;

/**
 * Restarts long-running workers after a change to the installed extensions or themes.
 * Workers load these once, when they start, so they never notice such a change themselves.
 */
class WorkerReloader
{
    protected bool $requested = false;

    /**
     * Reload the workers when the current request or command ends, however many changes it makes.
     */
    public function requestReload(): void
    {
        if ($this->requested) {
            return;
        }

        $this->requested = true;

        app()->terminating(fn() => $this->reload());
    }

    public function reload(): void
    {
        // The change is already saved, so a failure here is reported but not thrown.
        // Queue workers finish the job they are on, then exit for their supervisor to restart.
        rescue(fn(): int => Artisan::call('queue:restart'));
        rescue(fn() => $this->reloadOctane());
    }

    /**
     * Ask Octane, when installed, to reload the workers on this server. Runs as a separate process that
     * is not waited for: the reload waits for busy workers, one of which may be waiting for this process.
     */
    protected function reloadOctane(): void
    {
        if (blank(config('octane.server'))) {
            return;
        }

        Process::path(base_path())
            // Keeps it running after this process ends
            ->options(['create_new_console' => true])
            ->quietly()
            ->start([php_binary(), base_path('artisan'), 'octane:reload', '--no-interaction']);
    }
}
