<?php

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\Exceptions\InvalidFieldQuery;
use Spatie\QueryBuilder\Exceptions\InvalidFilterQuery;
use Spatie\QueryBuilder\Exceptions\InvalidIncludeQuery;
use Spatie\QueryBuilder\Exceptions\InvalidSortQuery;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\QueryBuilderRequest;
use Spatie\QueryBuilder\Tests\TestClasses\Models\TestModel;
use Spatie\QueryBuilder\Tests\TestClasses\QueryParameters\ArrayQueryParameters;

it('can apply filters using custom query parameters', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    $parameters = new ArrayQueryParameters([
        'filter' => [
            'name' => 'John',
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('can apply multiple filters using custom query parameters', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'John']);
    TestModel::factory()->create(['name' => 'Jane']);

    $parameters = new ArrayQueryParameters([
        'filter' => [
            'id' => $model->getKey(),
            'name' => 'John',
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters(
            AllowedFilter::exact('id'),
            AllowedFilter::exact('name'),
        )
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('can apply array filter values using custom query parameters', function () {
    $models = TestModel::factory()->count(3)->create();

    $ids = $models->take(2)->modelKeys();

    $parameters = new ArrayQueryParameters([
        'filter' => [
            'id' => $ids,
        ],
    ]);

    $result = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters(AllowedFilter::exact('id'))
        ->get();

    expect($result->modelKeys())->toEqualCanonicalizing($ids);
});

it('can apply sorts using custom query parameters', function () {
    TestModel::factory()->create(['name' => 'Alice']);
    TestModel::factory()->create(['name' => 'Charlie']);
    TestModel::factory()->create(['name' => 'Bob']);

    $parameters = new ArrayQueryParameters([
        'sort' => ['-name'],
    ]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedSorts('name')
        ->get();

    expect($models->pluck('name')->all())->toBe([
        'Charlie',
        'Bob',
        'Alice',
    ]);
});

it('can apply includes using custom query parameters', function () {
    $parameters = new ArrayQueryParameters([
        'include' => ['relatedModels'],
    ]);

    $query = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedIncludes('relatedModels');

    expect($query->getEloquentBuilder()->getEagerLoads())
        ->toHaveKey('relatedModels');
});

it('can select fields using custom query parameters', function () {
    TestModel::factory()->create(['name' => 'John']);

    $parameters = new ArrayQueryParameters([
        'fields' => [
            'test_models' => ['name'],
        ],
    ]);

    $model = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFields('name')
        ->first();

    expect($model->getAttributes())->toBe([
        'name' => 'John',
    ]);
});

it('can combine filters, sorts and fields using custom query parameters', function () {
    TestModel::factory()->create(['name' => 'John']);
    TestModel::factory()->create(['name' => 'Johnny']);
    TestModel::factory()->create(['name' => 'Jane']);

    $parameters = new ArrayQueryParameters([
        'filter' => [
            'name' => 'John',
        ],
        'sort' => ['-name'],
        'fields' => [
            'test_models' => ['name'],
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFields('name')
        ->allowedFilters(AllowedFilter::partial('name'))
        ->allowedSorts('name')
        ->get();

    expect($models->toArray())->toBe([
        ['name' => 'Johnny'],
        ['name' => 'John'],
    ]);
});

it('can use empty custom query parameters', function () {
    TestModel::factory()->count(3)->create();

    $parameters = new ArrayQueryParameters([]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters('name')
        ->allowedSorts('name')
        ->get();

    expect($models)->toHaveCount(3);
});

it('applies default filters when custom query parameters are empty', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    $parameters = new ArrayQueryParameters([]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters(
            AllowedFilter::exact('name')->default('John'),
        )
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('applies default sorts when custom query parameters are empty', function () {
    TestModel::factory()->create(['name' => 'Alice']);
    TestModel::factory()->create(['name' => 'Bob']);

    $parameters = new ArrayQueryParameters([]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->defaultSort('-name')
        ->get();

    expect($models->pluck('name')->all())->toBe([
        'Bob',
        'Alice',
    ]);
});

it('rejects disallowed filters from custom query parameters', function () {
    $parameters = new ArrayQueryParameters([
        'filter' => [
            'unknown' => 'value',
        ],
    ]);

    QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters('name');
})->throws(InvalidFilterQuery::class);

it('rejects disallowed sorts from custom query parameters', function () {
    $parameters = new ArrayQueryParameters([
        'sort' => ['unknown'],
    ]);

    QueryBuilder::for(TestModel::class, $parameters)
        ->allowedSorts('name');
})->throws(InvalidSortQuery::class);

it('rejects disallowed includes from custom query parameters', function () {
    $parameters = new ArrayQueryParameters([
        'include' => ['unknown'],
    ]);

    QueryBuilder::for(TestModel::class, $parameters)
        ->allowedIncludes('relatedModels');
})->throws(InvalidIncludeQuery::class);

it('rejects disallowed fields from custom query parameters', function () {
    $parameters = new ArrayQueryParameters([
        'fields' => [
            'test_models' => ['unknown'],
        ],
    ]);

    QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFields('name');
})->throws(InvalidFieldQuery::class);

it('can use a custom query builder request', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    $request = new class extends QueryBuilderRequest
    {
        public function filters(): Collection
        {
            return collect([
                'name' => $this->input('keyword'),
            ]);
        }
    };

    $request->merge(['keyword' => 'John']);

    $models = QueryBuilder::for(TestModel::class, $request)
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('prefers custom query parameters over the current request', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    request()->merge([
        'filter' => [
            'name' => 'Jane',
        ],
    ]);

    $parameters = new ArrayQueryParameters([
        'filter' => [
            'name' => 'John',
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class, $parameters)
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('still accepts an illuminate request', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    $request = Request::create('/', 'GET', [
        'filter' => [
            'name' => 'John',
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class, $request)
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});

it('uses the current request when no query parameters are provided', function () {
    $model = TestModel::factory()->create(['name' => 'John']);

    TestModel::factory()->create(['name' => 'Jane']);

    request()->merge([
        'filter' => [
            'name' => 'John',
        ],
    ]);

    $models = QueryBuilder::for(TestModel::class)
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models)->toHaveCount(1)
        ->and($models->first()->is($model))->toBeTrue();
});
