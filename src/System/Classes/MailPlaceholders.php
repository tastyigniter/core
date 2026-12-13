<?php

declare(strict_types=1);

namespace Igniter\System\Classes;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Legacy `{variable}` and `{list}...{/list}` placeholders of mail templates.
 *
 * Placeholders are read from the template source only: before the source is
 * rendered by Blade they are swapped for random markers, which are expanded
 * once Blade has run. Rendered variable values are never parsed, so a value
 * holding placeholder syntax stays text. Expanded values are HTML escaped,
 * except the rendered `{body}` of a layout and the `{slot}` of a partial.
 */
class MailPlaceholders
{
    protected const string NAME = '[A-Za-z0-9_.\-]+';

    /** Variables holding rendered HTML, expanded as is */
    protected const array HTML_VARIABLES = ['body', 'slot'];

    protected string $nonce;

    protected int $count = 0;

    /** @var array<int, string> Placeholder names, by marker number */
    protected array $names = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected array $data)
    {
        $this->nonce = 'tiph'.bin2hex(random_bytes(12));
    }

    /**
     * Replaces placeholders of known variables in the template source with markers.
     */
    public function protect(string $source): string
    {
        $source = (string)preg_replace_callback('#\{('.self::NAME.')\}(.*?)\{/\1\}#s', function(array $matches): string {
            if (!is_array($this->data[$matches[1]] ?? null)) {
                return $matches[0];
            }

            return $this->protectList($matches[1], $matches[2]);
        }, $source);

        return (string)preg_replace_callback('#\{('.self::NAME.')\}#', fn(array $matches): string => array_key_exists($matches[1], $this->data) && !is_array($this->data[$matches[1]])
            ? $this->marker('v', $matches[1])
            : $matches[0], $source);
    }

    /**
     * Expands the markers in the rendered output.
     */
    public function restore(string $output): string
    {
        if (!str_contains($output, $this->nonce)) {
            return $output;
        }

        return $this->expand($output, $this->data, true);
    }

    protected function protectList(string $name, string $content): string
    {
        // Inside a list every placeholder is a field of its rows, resolved when expanded
        $content = (string)preg_replace_callback('#\{('.self::NAME.')\}(.*?)\{/\1\}#s',
            fn(array $matches): string => $this->protectList($matches[1], $matches[2]),
            $content,
        );

        $content = (string)preg_replace_callback('#\{('.self::NAME.')\}#',
            fn(array $matches): string => $this->marker('v', $matches[1]),
            $content,
        );

        // The closing marker shares the number of the opening marker
        $open = $this->marker('o', $name);

        return $open.$content.$this->nonce.'c'.($this->count - 1).'x';
    }

    protected function marker(string $type, string $name): string
    {
        $id = $this->count++;
        $this->names[$id] = $name;

        return $this->nonce.$type.$id.'x';
    }

    protected function expand(string $content, array $context, bool $isRoot = false): string
    {
        $nonce = preg_quote($this->nonce, '#');

        $content = (string)preg_replace_callback('#'.$nonce.'o(\d+)x(.*?)'.$nonce.'c\1x#s', function(array $matches) use ($context, $isRoot): string {
            $name = $this->names[(int)$matches[1]];
            $rows = $context[$name] ?? null;
            if (!is_array($rows)) {
                return '{'.$name.'}'.$this->expand($matches[2], $context, $isRoot).'{/'.$name.'}';
            }

            $result = '';
            foreach ($rows as $row) {
                if (is_array($row)) {
                    $result .= $this->expand($matches[2], $row);
                }
            }

            return $result;
        }, $content);

        return (string)preg_replace_callback('#'.$nonce.'v(\d+)x#', function(array $matches) use ($context, $isRoot): string {
            $name = $this->names[(int)$matches[1]];
            if (!array_key_exists($name, $context) || is_array($context[$name])) {
                return '{'.$name.'}';
            }

            $value = $context[$name];
            if ($isRoot && in_array($name, self::HTML_VARIABLES, true)) {
                return match (true) {
                    $value instanceof Htmlable => $value->toHtml(),
                    is_scalar($value) => (string)$value,
                    default => '',
                };
            }

            return is_scalar($value) ? MailMarkdownGuard::escape((string)$value) : '';
        }, $content);
    }
}
