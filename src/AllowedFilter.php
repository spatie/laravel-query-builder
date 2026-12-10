<?php

namespace Spatie\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\Enums\FilterOperator;
use Spatie\QueryBuilder\Filters\Filter;
use Spatie\QueryBuilder\Filters\FiltersBeginsWith;
use Spatie\QueryBuilder\Filters\FiltersBelongsTo;
use Spatie\QueryBuilder\Filters\FiltersCallback;
use Spatie\QueryBuilder\Filters\FiltersEndsWith;
use Spatie\QueryBuilder\Filters\FiltersExact;
use Spatie\QueryBuilder\Filters\FiltersGroup;
use Spatie\QueryBuilder\Filters\FiltersOperator;
use Spatie\QueryBuilder\Filters\FiltersPartial;
use Spatie\QueryBuilder\Filters\FiltersScope;
use Spatie\QueryBuilder\Filters\FiltersTrashed;

/**
 * @consistent-constructor
 */
class AllowedFilter
{
    protected string $internalName;

    /** @var Collection<array-key, mixed> */
    protected Collection $ignored;

    protected mixed $default = null;

    protected bool $hasDefault = false;

    protected bool $nullable = false;

    protected bool $disabled = false;

    protected ?string $arrayValueDelimiter = null;

    /**
     * @param  Filter<*>  $filterClass
     */
    public function __construct(
        protected string $name,
        protected Filter $filterClass,
        ?string $internalName = null,
    ) {
        $this->ignored = Collection::make();

        $this->internalName = $internalName ?? $name;
    }

    /**
     * @param  QueryBuilder<*>  $query
     */
    public function filter(QueryBuilder $query, mixed $value): void
    {
        $this->applyTo($query->getEloquentBuilder(), $value);
    }

    /**
     * @param  Builder<Model>  $builder
     */
    public function applyTo(Builder $builder, mixed $value): void
    {
        $value = $this->splitFilterValue($value);

        if ($this->containsOnlyIgnoredValues($value)) {
            return;
        }

        $valueToFilter = $this->resolveValueForFiltering($value);

        if (! $this->nullable && is_null($valueToFilter)) {
            return;
        }

        ($this->filterClass)($builder, $valueToFilter, $this->internalName);
    }

    public function delimiter(string $delimiter): static
    {
        $this->arrayValueDelimiter = $delimiter;

        return $this;
    }

    public function getDelimiter(): string
    {
        return $this->arrayValueDelimiter ?? config('query-builder.delimiter', ',');
    }

    public static function exact(string $name, ?string $internalName = null, bool $addRelationConstraint = true): static
    {
        return new static($name, new FiltersExact($addRelationConstraint), $internalName);
    }

    public static function partial(string $name, ?string $internalName = null, bool $addRelationConstraint = true): static
    {
        return new static($name, new FiltersPartial($addRelationConstraint), $internalName);
    }

    public static function beginsWith(string $name, ?string $internalName = null, bool $addRelationConstraint = true): static
    {
        return new static($name, new FiltersBeginsWith($addRelationConstraint), $internalName);
    }

    public static function endsWith(string $name, ?string $internalName = null, bool $addRelationConstraint = true): static
    {
        return new static($name, new FiltersEndsWith($addRelationConstraint), $internalName);
    }

    public static function belongsTo(string $name, ?string $internalName = null): static
    {
        return new static($name, new FiltersBelongsTo, $internalName);
    }

    public static function scope(string $name, ?string $internalName = null): static
    {
        return new static($name, new FiltersScope, $internalName);
    }

    /**
     * @template TModel of Model
     *
     * @param  callable(Builder<TModel>, mixed, string): mixed  $callback
     */
    public static function callback(string $name, callable $callback, ?string $internalName = null): static
    {
        return new static($name, new FiltersCallback($callback), $internalName);
    }

    public static function trashed(string $name = 'trashed', ?string $internalName = null): static
    {
        return new static($name, new FiltersTrashed, $internalName);
    }

    /**
     * @param  Filter<*>  $filterClass
     */
    public static function custom(string $name, Filter $filterClass, ?string $internalName = null): static
    {
        return new static($name, $filterClass, $internalName);
    }

    public static function operator(
        string $name,
        FilterOperator $filterOperator,
        string $boolean = 'and',
        ?string $internalName = null,
        bool $addRelationConstraint = true,
    ): static {
        return new static($name, new FiltersOperator($addRelationConstraint, $filterOperator, $boolean), $internalName);
    }

    /**
     * @param  array<int, AllowedFilter>  $members
     */
    public static function groupOr(string $name, array $members): static
    {
        return new static($name, new FiltersGroup('or', $members));
    }

    /**
     * @param  array<int, AllowedFilter>  $members
     */
    public static function groupAnd(string $name, array $members): static
    {
        return new static($name, new FiltersGroup('and', $members));
    }

    /**
     * @return Filter<*>
     */
    public function getFilterClass(): Filter
    {
        return $this->filterClass;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isForFilter(string $filterName): bool
    {
        return $this->name === $filterName;
    }

    public function disable(bool $disabled = true): static
    {
        $this->disabled = $disabled;

        return $this;
    }

    public function isDisabled(): bool
    {
        return $this->disabled
            || ($this->filterClass instanceof FiltersGroup && ! $this->filterClass->hasEnabledMembers());
    }

    public function ignore(mixed ...$values): static
    {
        $this->ignored = $this->ignored
            ->merge($values)
            ->flatten();

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getIgnored(): array
    {
        return $this->ignored->toArray();
    }

    public function getInternalName(): string
    {
        return $this->internalName;
    }

    public function default(mixed $value): static
    {
        $this->hasDefault = true;
        $this->default = $value;

        if (is_null($value)) {
            $this->nullable(true);
        }

        return $this;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    public function nullable(bool $nullable = true): static
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function unsetDefault(): static
    {
        $this->hasDefault = false;
        $this->default = null;

        return $this;
    }

    protected function splitFilterValue(mixed $value): mixed
    {
        if ($this->filterValueSplittingDisabled()) {
            return $value;
        }

        $delimiter = $this->getDelimiter();

        if ($delimiter === '') {
            return $value;
        }

        if (is_array($value)) {
            return array_map(fn ($v) => $this->splitFilterValue($v), $value);
        }

        if (is_string($value) && Str::contains($value, $delimiter)) {
            return explode($delimiter, $value);
        }

        return $value;
    }

    protected function resolveValueForFiltering(mixed $value): mixed
    {
        if (! is_array($value)) {
            return ! $this->isIgnored($value) ? $value : null;
        }

        $remainingProperties = [];

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $resolvedItem = $this->resolveValueForFiltering($item);

                if (! is_null($resolvedItem)) {
                    $remainingProperties[$key] = $resolvedItem;
                }

                continue;
            }

            if (! $this->isIgnored($item)) {
                $remainingProperties[$key] = $item;
            }
        }

        if ($remainingProperties === []) {
            return null;
        }

        return array_is_list($value) ? array_values($remainingProperties) : $remainingProperties;
    }

    protected function isIgnored(mixed $value): bool
    {
        if (! is_bool($value)) {
            return $this->ignored->contains($value);
        }

        return $this->ignored->containsStrict($value)
            || $this->ignored->containsStrict($value ? 'true' : 'false');
    }

    protected function containsOnlyIgnoredValues(mixed $value): bool
    {
        if (! is_array($value)) {
            return $this->isIgnored($value);
        }

        foreach ($value as $item) {
            if (! $this->containsOnlyIgnoredValues($item)) {
                return false;
            }
        }

        return true;
    }

    protected function filterValueSplittingDisabled(): bool
    {
        return \is_null($this->arrayValueDelimiter)
            && ! config('query-builder.filter_value_splitting_enabled', true);
    }
}
