<?php

declare(strict_types=1);

namespace Igniter\System\Classes;

/**
 * Keeps variable values out of the Markdown pass of mail templates.
 *
 * While a Markdown template renders, escaped echoes and legacy placeholders
 * output an inert marker instead of the value. The template is parsed as
 * Markdown with only the markers in place, then the escaped values are put
 * back. A value holding Markdown syntax (headings, links, images, lists)
 * therefore stays text, the same as a value holding HTML.
 */
final class MailMarkdownGuard
{
    /** Echo format compiled into Blade views rendered for Markdown */
    public const string ECHO_FORMAT = '\\'.self::class.'::escape(%s)';

    /** @var array<int, self> */
    protected static array $stack = [];

    protected string $nonce;

    /** @var array<int, string> Escaped values, by marker number */
    protected array $values = [];

    public function __construct()
    {
        $this->nonce = 'timd'.bin2hex(random_bytes(12));
    }

    public static function begin(): self
    {
        return self::$stack[] = new self;
    }

    public static function end(self $guard): void
    {
        $index = array_search($guard, self::$stack, true);
        if ($index !== false) {
            array_splice(self::$stack, $index, 1);
        }
    }

    public static function current(): ?self
    {
        return self::$stack === [] ? null : end(self::$stack);
    }

    /**
     * HTML escapes a value, as Blade's `e()` does, and holds it back from
     * Markdown when a Markdown template is rendering.
     */
    public static function escape(mixed $value, bool $doubleEncode = true): string
    {
        $html = e($value, $doubleEncode);

        return ($guard = self::current()) instanceof self ? $guard->hold($html) : $html;
    }

    public function hold(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $id = count($this->values);
        $this->values[$id] = $html;

        return $this->nonce.$id.'x';
    }

    /**
     * Applies a callback to every held value, such as expanding the
     * placeholder markers of the view the value was echoed in.
     *
     * @param callable(string): string $callback
     */
    public function transform(callable $callback): void
    {
        foreach ($this->values as $id => $value) {
            $this->values[$id] = $callback($value);
        }
    }

    /**
     * Puts the held values back into the parsed output.
     */
    public function restore(string $output): string
    {
        // Held values may hold markers of values expanded into them
        for ($depth = 0; $depth < 5 && $this->values !== [] && str_contains($output, $this->nonce); $depth++) {
            $output = $this->restoreOnce($output);
        }

        return $output;
    }

    protected function restoreOnce(string $output): string
    {
        $nonce = preg_quote($this->nonce, '/');

        // A value used as a link or image address may not carry a script URL
        $output = (string)preg_replace_callback('/(\b(?:href|src)\s*=\s*["\']?\s*)'.$nonce.'(\d+)x/i', function(array $matches): string {
            $value = $this->values[(int)$matches[2]] ?? '';
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $scheme = strtolower((string)preg_replace('/[\x00-\x20]+/', '', $decoded));

            return $matches[1].(preg_match('/^(?:javascript|vbscript|data|file):/', $scheme) ? '' : $value);
        }, $output);

        return (string)preg_replace_callback('/'.$nonce.'(\d+)x/', fn(array $matches): string => $this->values[(int)$matches[1]] ?? '', $output);
    }
}
