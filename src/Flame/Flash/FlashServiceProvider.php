<?php

declare(strict_types=1);

namespace Igniter\Flame\Flash;

use Illuminate\Support\ServiceProvider;
use Override;

class FlashServiceProvider extends ServiceProvider
{
    /**
     * Register the service provider.
     */
    #[Override]
    public function register(): void
    {
        $this->app->bind(FlashStore::class);

        // Scoped: it holds request state (see the Octane audit, CORE-17), so each request gets its own.
        $this->app->scoped('flash', FlashBag::class);
    }
}
