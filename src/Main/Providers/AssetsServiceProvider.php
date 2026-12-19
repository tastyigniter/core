<?php

declare(strict_types=1);

namespace Igniter\Main\Providers;

use Igniter\Flame\Support\Facades\Igniter;
use Igniter\Main\Classes\ThemeManager;
use Igniter\System\Libraries\Assets;
use Illuminate\Support\ServiceProvider;
use Override;

class AssetsServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerAssets();
    }

    protected function registerAssets()
    {
        // Decided when assets are resolved, once per request, not when the
        // application boots: long-running workers boot without a real request.
        $this->app->resolving('assets', function(Assets $manager) {
            if ($this->app->runningInConsole() || Igniter::runningInAdmin()) {
                return;
            }

            $manager->registerSourcePath(Igniter::themesPath());

            if ($activeTheme = resolve(ThemeManager::class)->getActiveTheme()) {
                $manager->addAssetsFromThemeManifest($activeTheme);
            }
        });
    }
}
