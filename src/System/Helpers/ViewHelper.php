<?php

declare(strict_types=1);

namespace Igniter\System\Helpers;

use Igniter\Flame\Support\RequestCache;
use Illuminate\Support\Facades\View;

class ViewHelper
{
    /**
     * Returns shared view variables, this should be used for simple rendering cycles.
     * Such as content blocks and mail templates. They are remembered for one request.
     */
    public static function getGlobalVars(): array
    {
        return RequestCache::instance()->remember('viewHelper.globalVars', fn(): array => array_filter(
            View::getShared(), fn($var): bool => is_scalar($var) || is_array($var),
        ));
    }
}
