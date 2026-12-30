<?php

namespace Spatie\QueryBuilder;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @consistent-constructor
 */
class QueryBuilderRequest extends Request implements QueryParameters
{
    public static function fromRequest(Request $request): static
    {
        return static::createFrom($request, new static);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function toParameterArray(mixed $parts): array
    {
        if (is_array($parts)) {
            return array_filter($parts, fn (mixed $part) => is_scalar($part));
        }

        if (is_null($parts) || $parts === '') {
            return [];
        }

        $delimiter = $this->delimiter();

        if ($delimiter === '') {
            return [(string) $parts];
        }

        return explode($delimiter, (string) $parts);
    }

    /**
     * @return Collection<array-key, string>
     */
    public function includes(): Collection
    {
        $includeParameterName = config('query-builder.parameters.include', 'include');

        $includeParts = $this->getRequestData($includeParameterName);

        return collect($this->toParameterArray($includeParts))->filter();
    }

    /**
     * @return Collection<array-key, string>
     */
    public function appends(): Collection
    {
        $appendParameterName = config('query-builder.parameters.append', 'append');

        $appendParts = $this->getRequestData($appendParameterName);

        return collect($this->toParameterArray($appendParts))->filter();
    }

    /**
     * @return Collection<string, non-empty-array<array-key, string>>
     */
    public function fields(): Collection
    {
        $fieldsParameterName = config('query-builder.parameters.fields', 'fields');
        $fieldsData = $this->getRequestData($fieldsParameterName);

        $fieldsPerTable = collect(is_array($fieldsData) ? $fieldsData : $this->toParameterArray($fieldsData));

        if ($fieldsPerTable->isEmpty()) {
            return collect();
        }

        $fields = [];

        $fieldsPerTable->each(function (mixed $tableFields, mixed $model) use (&$fields) {
            if (is_numeric($model) && ! is_scalar($tableFields)) {
                return;
            }

            if (is_numeric($model)) {
                $model = Str::contains($tableFields, '.') ? Str::beforeLast($tableFields, '.') : '_';
            }

            $tableFields = array_map(function (string $field) {
                return Str::afterLast($field, '.');
            }, $this->toParameterArray($tableFields));

            if ($tableFields === []) {
                return;
            }

            if (! isset($fields[$model])) {
                $fields[$model] = [];
            }

            $fields[$model] = array_merge($fields[$model], $tableFields);
        });

        return collect($fields);
    }

    /**
     * @return Collection<array-key, string>
     */
    public function sorts(): Collection
    {
        $sortParameterName = config('query-builder.parameters.sort', 'sort');

        $sortParts = $this->getRequestData($sortParameterName);

        return collect($this->toParameterArray($sortParts))->filter();
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public function filters(): Collection
    {
        $filterParameterName = config('query-builder.parameters.filter', 'filter');

        $filterParts = $this->getRequestData($filterParameterName, []);

        if (is_string($filterParts)) {
            return collect();
        }

        /** @var iterable<array-key, mixed> $filterParts */
        $filters = collect($filterParts);

        return $filters->map(fn (mixed $value): mixed => $this->getFilterValue($value));
    }

    protected function getFilterValue(mixed $value): mixed
    {
        if (empty($value)) {
            return $value;
        }

        if (is_array($value)) {
            return array_map(fn (mixed $nestedValue): mixed => $this->getFilterValue($nestedValue), $value);
        }

        if ($value === 'true') {
            return true;
        }

        if ($value === 'false') {
            return false;
        }

        return $value;
    }

    protected function getRequestData(?string $key = null, mixed $default = null): mixed
    {
        return $this->input($key, $default);
    }

    protected function delimiter(): string
    {
        return config('query-builder.delimiter', ',');
    }
}
