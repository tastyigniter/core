<?php

declare(strict_types=1);

namespace Igniter\Main\Traits;

use Igniter\Flame\Support\RequestCache;
use Igniter\Main\Template\Page;
use Igniter\System\Models\Page as PageModel;

/**
 * Pages and page options are remembered for one request (see RequestCache).
 */
trait UsesPage
{
    public function findStaticPage($id): ?PageModel
    {
        return RequestCache::instance()->remember('usesPage.staticPage.'.$id, fn() => PageModel::find($id));
    }

    public function getStaticPagePermalink($id): string
    {
        $page = $this->findStaticPage($id);

        return $page->permalink_slug ?? '';
    }

    public static function getThemePageOptions(): array
    {
        return RequestCache::instance()->remember('usesPage.themePageOptions', fn(): array => Page::getDropdownOptions());
    }

    public static function getStaticPageOptions(): array
    {
        return RequestCache::instance()->remember('usesPage.staticPageOptions', fn(): array => PageModel::getDropdownOptions()->all());
    }
}
