<?php

declare(strict_types=1);

namespace Igniter\System\Console\Commands;

use Igniter\Main\Classes\Theme;
use Igniter\Main\Classes\ThemeManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Foundation\Console\VendorPublishCommand;
use Override;

#[Description('Publish any publishable assets from themes')]
#[Signature('igniter:theme-vendor-publish
    {--existing : Publish and overwrite only the files that have already been published}
    {--all : Publish assets for all themes without prompt.}
    {--theme=* : One or many theme that have assets you want to publish.}
    {--force : Force publish.}')]
class ThemeVendorPublish extends VendorPublishCommand
{
    use ConfirmableTrait;

    /**
     * The themes to publish.
     */
    protected array $themes = [];

    /**
     * Execute the console command.
     */
    #[Override]
    public function handle(): void
    {
        $this->comment('Publishing theme assets...');

        $this->determineWhatShouldBePublished();

        foreach ($this->themes as $theme) {
            $this->publishTheme($theme);
        }

        $this->info('Publishing complete.');
    }

    #[Override]
    protected function determineWhatShouldBePublished()
    {
        $themeManager = resolve(ThemeManager::class);

        $themeManager->loadThemes();

        if (!$this->option('theme')) {
            $this->themes = $themeManager->listThemes();
        }

        foreach ((array)$this->option('theme') as $theme) {
            $this->themes[$theme] = $themeManager->findTheme($theme);
        }
    }

    /**
     * Publishes the assets for a theme.
     */
    protected function publishTheme(Theme $theme)
    {
        $published = false;

        foreach ($theme->getPathsToPublish() as $from => $publishTo) {
            $this->publishItem($from, $publishTo);

            $published = true;
        }

        if ($published === false) {
            $this->comment('No publishable resources for theme ['.$theme->getName().'].');
        }
    }
}
