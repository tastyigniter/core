<?php

declare(strict_types=1);

namespace Igniter\Main\Models;

use Igniter\Flame\Database\Model;
use Igniter\Flame\Support\RequestCache;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Template\Layout;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Support\Carbon;

/**
 * A theme page as edited in the page builder: its sections, and its settings when
 * the page file cannot be written (a locked theme, or a page without a file).
 *
 * @property int $id
 * @property string $theme_code
 * @property string $page_code
 * @property array<int, array<string, mixed>>|null $sections
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @mixin \Illuminate\Database\Eloquent\Model
 */
#[Fillable(['theme_code', 'page_code', 'sections', 'settings'])]
#[Table(name: 'theme_pages')]
class ThemePage extends Model
{
    public $timestamps = true;

    /** RequestCache key prefix of the saved page settings by theme code, read once per request. */
    protected const string SETTINGS_CACHE_PREFIX = 'themePage.settings.';

    public static function findFor(string $themeCode, string $pageCode): ?self
    {
        return self::query()
            ->where('theme_code', $themeCode)
            ->where('page_code', $pageCode)
            ->first();
    }

    /**
     * Saves the settings of a page. Empty settings remove them, and the row too
     * when it holds no sections either.
     */
    public static function saveSettings(string $themeCode, string $pageCode, array $settings): void
    {
        $model = self::firstOrNew(['theme_code' => $themeCode, 'page_code' => $pageCode]);
        $model->settings = $settings ?: null;

        if ($model->settings === null && $model->sections === null) {
            $model->exists && $model->delete();
        } elseif ($model->exists || $model->settings !== null) {
            $model->save();
        }

        RequestCache::instance()->forget(self::SETTINGS_CACHE_PREFIX.$themeCode);
    }

    /**
     * Saved settings of a page by theme code, for pages as they load.
     */
    public static function settingsFor(string $themeCode, string $pageCode): array
    {
        return (array)(self::allSettingsFor($themeCode)[$pageCode] ?? []);
    }

    /**
     * Page addresses saved in the database for a theme, by page code.
     *
     * @return array<string, mixed>
     */
    public static function permalinksFor(string $themeCode): array
    {
        $permalinks = array_filter(array_map(
            fn(array $settings): mixed => $settings['permalink'] ?? null,
            self::allSettingsFor($themeCode),
        ));
        ksort($permalinks);

        return $permalinks;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected static function allSettingsFor(string $themeCode): array
    {
        return RequestCache::instance()->remember(self::SETTINGS_CACHE_PREFIX.$themeCode, fn(): array => (array)rescue(
            fn(): array => self::query()
                ->where('theme_code', $themeCode)
                ->whereNotNull('settings')
                ->pluck('settings', 'page_code')
                ->map(fn($settings): array => (array)$settings)
                ->all(),
            [], false,
        ));
    }

    /**
     * Saved settings of a page as it loads in a theme: a child theme also takes its parent's.
     */
    public static function resolveSettings(string $themeCode, string $pageCode): array
    {
        $parentCode = resolve(ThemeManager::class)->findTheme($themeCode)?->getParentName();

        return array_merge(
            $parentCode ? self::settingsFor($parentCode, $pageCode) : [],
            self::settingsFor($themeCode, $pageCode),
        );
    }

    /**
     * Layout options for the page settings form.
     */
    public function getLayoutOptions(): array
    {
        return Layout::getDropdownOptions($this->theme_code);
    }

    public static function clearSettingsCache(): void
    {
        RequestCache::instance()->forgetPrefix(self::SETTINGS_CACHE_PREFIX);
    }

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'settings' => 'array',
        ];
    }
}
