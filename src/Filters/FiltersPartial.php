<?php

namespace Spatie\QueryBuilder\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Filters\Concerns\HandlesRelationConstraints;

/**
 * @template TModel of Model
 *
 * @implements Filter<TModel>
 */
class FiltersPartial implements Filter
{
    /** @use HandlesRelationConstraints<TModel> */
    use HandlesRelationConstraints;

    public function __construct(protected bool $addRelationConstraint = true) {}

    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        if (is_array($value)) {
            $value = array_filter($value, fn (mixed $item) => is_scalar($item) && $item != '');

            if (count($value) === 0) {
                return;
            }
        }

        if ($this->addRelationConstraint && $this->isRelationProperty($query, $property)) {
            $this->withRelationConstraint($query, $value, $property);

            return;
        }

        $wrappedProperty = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($property));
        $databaseDriver = $this->getDatabaseDriver($query);

        if (is_array($value)) {
            $sqlParts = [];
            $allBindings = [];

            foreach ($value as $partialValue) {
                [$sql, $bindings] = $this->getWhereRawParameters($partialValue, $wrappedProperty, $databaseDriver);
                $sqlParts[] = $sql;
                array_push($allBindings, ...$bindings);
            }

            // A single whereRaw call: Laravel re-casts all bindings on every whereRaw call, which made one call per value quadratic.
            $query->whereRaw('('.implode(' or ', $sqlParts).')', $allBindings);

            return;
        }

        [$sql, $bindings] = $this->getWhereRawParameters($value, $wrappedProperty, $databaseDriver);
        $query->whereRaw($sql, $bindings);
    }

    /**
     * @param  Builder<TModel>  $query
     */
    protected function getDatabaseDriver(Builder $query): string
    {
        return $query->getConnection()->getDriverName(); /** @phpstan-ignore-line */
    }

    /**
     * @return array{string, array<int, string>}
     */
    protected function getWhereRawParameters(mixed $value, string $property, string $driver): array
    {
        $value = mb_strtolower((string) $value, 'UTF8');

        return [
            "LOWER({$property}) LIKE ?".self::maybeSpecifyEscapeChar($driver),
            ['%'.self::escapeLike($value).'%'],
        ];
    }

    protected static function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '_', '%'],
            ['\\\\', '\\_', '\\%'],
            $value,
        );
    }

    /**
     * @param  'sqlite'|'pgsql'|'sqlsrc'|'mysql'|'mariadb'  $driver
     */
    protected static function maybeSpecifyEscapeChar(string $driver): string
    {
        if (! in_array($driver, ['sqlite', 'sqlsrv'])) {
            return '';
        }

        return " ESCAPE '\'";
    }
}
