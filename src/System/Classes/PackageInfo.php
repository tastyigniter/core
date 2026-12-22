<?php

declare(strict_types=1);

namespace Igniter\System\Classes;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class PackageInfo
{
    public const string CORE = 'tastyigniter/core';

    public const string CORE_CODE = 'tastyigniter';

    public const string CORE_TYPE = 'core';

    public const array CORE_MANIFEST = [
        'code' => self::CORE_CODE,
        'name' => 'TastyIgniter Core',
        'description' => 'The core package for TastyIgniter',
    ];

    protected ?array $iconCache = null;

    final public function __construct(
        public string $code,
        public string $package,
        public string $type,
        public string $name,
        public string $version,
        public string $author = '',
        public string $description = '',
        public array|string $icon = [],
        public string $installedVersion = '',
        public string $publishedAt = '',
        public array $tags = [],
        public string $hash = '',
        public string $updatedAt = '',
        public string $homepage = '',
        public bool $changeLogUnavailable = false,
    ) {}

    public static function fromArray(array $array): static
    {
        return new static(
            $array['code'],
            $array['package'],
            $array['type'],
            $array['name'],
            $array['version'],
            $array['author'] ?? '',
            $array['description'] ?? '',
            $array['icon'] ?? [],
            $array['installedVersion'] ?? '',
            $array['published_at'] ?? $array['publishedAt'] ?? '',
            $array['tags'] ?? [],
            $array['hash'] ?? '',
            $array['updated_at'] ?? $array['updatedAt'] ?? '',
            $array['homepage'] ?? '',
            (bool)($array['changeLogUnavailable'] ?? false),
        );
    }

    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'package' => $this->package,
            'type' => $this->type,
            'name' => $this->name,
            'version' => $this->version,
            'author' => $this->author,
            'description' => $this->description,
            'icon' => $this->icon,
            'installedVersion' => $this->installedVersion,
            'publishedAt' => $this->publishedAt,
            'tags' => $this->tags,
            'hash' => $this->hash,
            'updatedAt' => $this->updatedAt,
            'homepage' => $this->homepage,
            'changeLogUnavailable' => $this->changeLogUnavailable,
        ];
    }

    public function isCore(): bool
    {
        return $this->package === self::CORE;
    }

    public function icon(string $key, mixed $default): string
    {
        $this->iconCache ??= generate_extension_icon($this->icon);

        return array_get($this->iconCache, $key, $default);
    }

    public function changeLog(): HtmlString|string
    {
        $html = collect(array_get($this->tags, 'data', []))
            ->filter(fn(array $tag): bool => filled($tag['description'] ?? null))
            ->map(fn(array $tag): string => sprintf(
                '<div class="release-note mb-3"><h4 class="release-note-version fw-bold border-bottom pb-2">%s</h6>%s</div>',
                e($tag['tag'] ?? ''),
                Str::markdown($tag['description'], [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]),
            ))
            ->implode('');

        return $html === '' ? '' : new HtmlString($html);
    }

    public function publishedAt(): string
    {
        return make_carbon($this->publishedAt)->isoFormat(lang('igniter::system.moment.date_format'));
    }
}
