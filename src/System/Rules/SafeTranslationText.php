<?php

declare(strict_types=1);

namespace Igniter\System\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a translation string only contains plain text and a small
 * allowlist of inline HTML tags, so translated strings printed unescaped
 * in admin views cannot inject scripts or markup.
 */
class SafeTranslationText implements ValidationRule
{
    /**
     * Allowed tags and the attributes each tag may carry.
     *
     * @var array<string, list<string>>
     */
    protected const array ALLOWED_TAGS = [
        'a' => ['href', 'target', 'rel'],
        'b' => [],
        'strong' => [],
        'i' => ['class'],
        'em' => [],
        'u' => [],
        'br' => [],
        'code' => [],
        'small' => [],
        'span' => ['class'],
    ];

    protected const array ALLOWED_URL_SCHEMES = ['http', 'https', 'mailto'];

    protected const string TAG_PATTERN = '/\G<(\/?)([a-zA-Z][a-zA-Z0-9]*)((?:\s+[a-zA-Z][a-zA-Z0-9_-]*\s*=\s*(?:"[^"<>]*"|\'[^\'<>]*\'))*)\s*(\/?)>/';

    protected const string ATTRIBUTE_PATTERN = '/([a-zA-Z][a-zA-Z0-9_-]*)\s*=\s*(?:"([^"<>]*)"|\'([^\'<>]*)\')/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$this->passes($value)) {
            $fail('igniter::system.languages.alert_unsafe_translation')->translate();
        }
    }

    public function passes(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (!is_string($value) || str_contains($value, "\0")) {
            return false;
        }

        $offset = 0;
        while (($position = strpos($value, '<', $offset)) !== false) {
            // Every "<" must start a well-formed, allowed tag. This rejects comments,
            // doctype/processing instructions, unclosed tags and stray "<" characters.
            if (!preg_match(self::TAG_PATTERN, $value, $matches, 0, $position)) {
                return false;
            }

            [$tag, $isClosing, $tagName, $attributes] = $matches;
            if (!$this->isAllowedTag(strtolower($tagName), $isClosing === '/', $attributes)) {
                return false;
            }

            $offset = $position + strlen($tag);
        }

        return true;
    }

    protected function isAllowedTag(string $tagName, bool $isClosing, string $attributes): bool
    {
        if (!array_key_exists($tagName, self::ALLOWED_TAGS)) {
            return false;
        }

        if (trim($attributes) === '') {
            return true;
        }

        if ($isClosing) {
            return false;
        }

        preg_match_all(self::ATTRIBUTE_PATTERN, $attributes, $matches, PREG_SET_ORDER);

        $seen = [];
        foreach ($matches as $match) {
            $name = strtolower($match[1]);
            $attributeValue = ($match[3] ?? '') !== '' ? $match[3] : $match[2];

            if (isset($seen[$name]) || !in_array($name, self::ALLOWED_TAGS[$tagName], true)) {
                return false;
            }

            $seen[$name] = true;

            if (!$this->isAllowedAttributeValue($name, $attributeValue)) {
                return false;
            }
        }

        return true;
    }

    protected function isAllowedAttributeValue(string $name, string $value): bool
    {
        return match ($name) {
            'href' => $this->isAllowedUrl($value),
            'target' => in_array(strtolower($value), ['_blank', '_self', '_parent', '_top'], true),
            'rel', 'class' => preg_match('/^[A-Za-z0-9_\- ]*$/', $value) === 1,
            default => false,
        };
    }

    protected function isAllowedUrl(string $url): bool
    {
        // Only "&amp;" is allowed as a character reference, browsers decode other
        // references (even without a trailing ";") which could hide a scheme.
        if (preg_match('/&(?!amp;)/', $url)) {
            return false;
        }

        $url = str_replace('&amp;', '&', $url);

        // Browsers ignore ASCII whitespace and control characters inside a URL scheme
        $normalized = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';

        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $normalized, $matches)) {
            return in_array(strtolower($matches[1]), self::ALLOWED_URL_SCHEMES, true);
        }

        // No scheme, so a relative URL, fragment or placeholder such as ":url" or "%s"
        return true;
    }
}
