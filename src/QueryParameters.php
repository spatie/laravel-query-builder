<?php

namespace Spatie\QueryBuilder;

use Illuminate\Support\Collection;

interface QueryParameters
{
    /**
     * @return Collection<array-key, mixed>
     */
    public function filters(): Collection;

    /**
     * @return Collection<array-key, string>
     */
    public function sorts(): Collection;

    /**
     * @return Collection<array-key, string>
     */
    public function includes(): Collection;

    /**
     * @return Collection<string, non-empty-array<array-key, string>>
     */
    public function fields(): Collection;
}
