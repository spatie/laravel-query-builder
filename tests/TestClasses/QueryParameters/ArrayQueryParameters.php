<?php

namespace Spatie\QueryBuilder\Tests\TestClasses\QueryParameters;

use Illuminate\Support\Collection;
use Spatie\QueryBuilder\QueryParameters;

class ArrayQueryParameters implements QueryParameters
{
    public function __construct(
        protected array $parameters,
    ) {}

    public function filters(): Collection
    {
        return collect($this->parameters['filter'] ?? []);
    }

    public function sorts(): Collection
    {
        return collect($this->parameters['sort'] ?? []);
    }

    public function includes(): Collection
    {
        return collect($this->parameters['include'] ?? []);
    }

    public function fields(): Collection
    {
        return collect($this->parameters['fields'] ?? []);
    }
}
