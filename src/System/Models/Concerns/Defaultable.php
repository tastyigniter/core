<?php

declare(strict_types=1);

namespace Igniter\System\Models\Concerns;

use Igniter\Flame\Support\RequestCache;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

trait Defaultable
{
    /**
     * Default models are remembered for one request (see RequestCache), so long-running
     * workers such as Octane read the current default on every request.
     */
    protected const string DEFAULTABLE_CACHE_PREFIX = 'defaultable.';

    public static function bootDefaultable(): void
    {
        static::extend(function(self $model) {
            $model->mergeCasts([$model->defaultableGetColumn() => 'boolean']);

            if ($model->getGuarded() || $model->getFillable()) {
                $model->mergeFillable([$model->defaultableGetColumn()]);
            }
        });

        static::created(function(self $model) {
            if ($model->isDefault()) {
                $model->makeDefault();
            }
        });

        static::saved(function(self $model) {
            if ($model->wasChanged($model->defaultableGetColumn()) && $model->isDefault()) {
                $model->makeDefault();
            }

            static::clearDefaultModel();
        });

        static::deleted(function(self $model) {
            static::clearDefaultModel();
        });
    }

    public static function updateDefault(mixed $id): bool
    {
        /** @var static $model */
        return ($model = static::firstWhere((new static)->defaultableKeyName(), $id)) && $model->makeDefault();
    }

    public static function getDefaultKey(): mixed
    {
        return ($default = static::getDefault())
            ? $default->{$default->defaultableKeyName()} : null;
    }

    public static function getDefault(): ?static
    {
        $cache = RequestCache::instance();
        $cacheKey = static::DEFAULTABLE_CACHE_PREFIX.static::class;
        if ($cache->has($cacheKey)) {
            return $cache->get($cacheKey);
        }

        /** @var static $defaultModel */
        if (!$defaultModel = (new static)->defaultableFindQuery()->applyDefaultable()->first()) {
            /** @var static $defaultModel */
            if ($defaultModel = (new static)->defaultableFindQuery()->first()) {
                $defaultModel->makeDefault();
            }
        }

        return $cache->put($cacheKey, $defaultModel);
    }

    public static function clearDefaultModel(): void
    {
        RequestCache::instance()->forget(static::DEFAULTABLE_CACHE_PREFIX.static::class);
    }

    public static function clearDefaultModels(): void
    {
        RequestCache::instance()->forgetPrefix(static::DEFAULTABLE_CACHE_PREFIX);
    }

    public function makeDefault(): bool
    {
        if ($this->defaultableUsesSwitchable() && !$this->{$this->switchableGetColumn()}) {
            throw ValidationException::withMessages([$this->switchableGetColumn() => sprintf(
                lang('igniter::admin.alert_error_set_default'), $this->defaultableName(),
            )]);
        }

        // One transaction: between the two updates no record is the default, and a request that looked for
        // the default then (getDefault) would make the first record the default as well.
        $this->getConnection()->transaction(fn() => static::withoutTimestamps(function() {
            $this->defaultable()
                ->where($this->defaultableGetColumn(), '!=', 0)
                ->update([$this->defaultableGetColumn() => 0]);

            $this->defaultable()
                ->where($this->defaultableKeyName(), $this->{$this->defaultableKeyName()})
                ->update([$this->defaultableGetColumn() => 1]);
        }));

        static::clearDefaultModel();

        return true;
    }

    public function isDefault(): bool
    {
        return (bool)$this->{$this->defaultableGetColumn()};
    }

    public function defaultableGetColumn(): string
    {
        if (defined(static::class.'::DEFAULTABLE_COLUMN')) {
            return static::DEFAULTABLE_COLUMN;
        }

        return 'is_default';
    }

    public function defaultableName(): string
    {
        return $this->name;
    }

    public function defaultableKeyName(): string
    {
        return $this->getKeyName();
    }

    public function defaultable(): Builder
    {
        return static::query();
    }

    public function scopeWhereIsDefault(Builder $query): Builder
    {
        return $this->scopeApplyDefaultable($query);
    }

    public function scopeWhereNotDefault(Builder $query): Builder
    {
        return $this->scopeApplyDefaultable($query, false);
    }

    public function scopeApplyDefaultable(Builder $query, bool $default = true): Builder
    {
        return $default
            ? $query->where($this->qualifyColumn($this->defaultableGetColumn()), true)
            : $query->where($this->qualifyColumn($this->defaultableGetColumn()), '!=', true);
    }

    protected function defaultableUsesSwitchable(): bool
    {
        return in_array(Switchable::class, class_uses_recursive(static::class));
    }

    protected function defaultableFindQuery(): Builder|static
    {
        $query = static::query();
        if ($this->defaultableUsesSwitchable()) {
            $query->whereIsEnabled();
        }

        return $query;
    }
}
