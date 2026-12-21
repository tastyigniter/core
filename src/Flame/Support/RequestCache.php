<?php

declare(strict_types=1);

namespace Igniter\Flame\Support;

use Closure;

/**
 * Values remembered for the length of one request (or queued job).
 *
 * It is a scoped container binding, so long-running workers such as Octane and
 * queue workers start every request or job without the previous one's values.
 * Use it instead of static properties for data read from the database, settings
 * or the filesystem.
 */
class RequestCache
{
    protected array $items = [];

    public static function instance(): static
    {
        return resolve(static::class);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->items);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->has($key) ? $this->items[$key] : $default;
    }

    public function put(string $key, mixed $value): mixed
    {
        return $this->items[$key] = $value;
    }

    /**
     * Returns the remembered value, or remembers what the callback returns, null included.
     */
    public function remember(string $key, Closure $callback): mixed
    {
        if ($this->has($key)) {
            return $this->items[$key];
        }

        return $this->items[$key] = $callback();
    }

    public function forget(string $key): void
    {
        unset($this->items[$key]);
    }

    /**
     * Forgets every value whose key starts with the prefix.
     */
    public function forgetPrefix(string $prefix): void
    {
        foreach (array_keys($this->items) as $key) {
            if (str_starts_with((string)$key, $prefix)) {
                unset($this->items[$key]);
            }
        }
    }

    public function flush(): void
    {
        $this->items = [];
    }
}
