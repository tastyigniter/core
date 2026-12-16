<?php

declare(strict_types=1);

namespace Igniter\System\DashboardWidgets;

use DOMDocument;
use DOMElement;
use Igniter\Admin\Classes\BaseDashboardWidget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Override;
use Throwable;

/**
 * TastyIgniter news dashboard widget.
 */
class News extends BaseDashboardWidget
{
    /**
     * @var string A unique alias to identify this widget.
     */
    protected string $defaultAlias = 'news';

    public string $newsRss = 'https://tastyigniter.com/feed';

    #[Override]
    public function render(): string
    {
        $this->prepareVars();

        return $this->makePartial('news/news');
    }

    #[Override]
    public function defineProperties(): array
    {
        return [
            'title' => [
                'label' => 'igniter::admin.dashboard.label_widget_title',
                'default' => 'igniter::admin.dashboard.text_news',
            ],
            'newsCount' => [
                'label' => 'igniter::admin.dashboard.text_news_count',
                'default' => 6,
                'type' => 'select',
                'options' => array_combine(range(1, 10), range(1, 10)),
                'validationRule' => 'required|integer',
            ],
        ];
    }

    protected function prepareVars()
    {
        $this->vars['newsFeed'] = $this->loadFeedItems();
    }

    protected function loadFeedItems(): array
    {
        return array_slice($this->fetchFeedItems(), 0, max((int)$this->property('newsCount'), 0));
    }

    /**
     * Returns the feed entries, cached for a few hours so the dashboard
     * does not request the feed on every load.
     */
    protected function fetchFeedItems(): array
    {
        $cacheKey = 'igniter.dashboard.news.'.md5($this->newsRss);
        if (is_array($items = Cache::get($cacheKey))) {
            return $items;
        }

        if ($items = $this->parseFeed($this->requestFeed())) {
            Cache::put($cacheKey, $items, now()->addHours(6));
        }

        return $items;
    }

    protected function requestFeed(): ?string
    {
        try {
            $response = Http::timeout(5)->get($this->newsRss);

            return $response->successful() ? $response->body() : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function parseFeed(?string $xml): array
    {
        if (!$xml || !class_exists(DOMDocument::class)) {
            return [];
        }

        $dom = new DOMDocument;
        $useInternalErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadXML($xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }

        if (!$loaded) {
            return [];
        }

        $items = [];
        foreach ($dom->getElementsByTagName('entry') as $entry) {
            $link = $entry->getElementsByTagName('link')->item(0);
            $items[] = [
                'title' => $entry->getElementsByTagName('title')->item(0)?->nodeValue,
                'description' => $entry->getElementsByTagName('summary')->item(0)?->nodeValue,
                'link' => $link instanceof DOMElement ? $link->getAttribute('href') : null,
                'date' => $entry->getElementsByTagName('updated')->item(0)?->nodeValue,
            ];
        }

        return $items;
    }
}
