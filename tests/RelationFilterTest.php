<?php

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\Enums\FilterOperator;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\Tests\TestClasses\Models\RelatedModel;
use Spatie\QueryBuilder\Tests\TestClasses\Models\TestModel;

beforeEach(function () {
    $this->models = TestModel::factory()->count(5)->create();

    $this->models->each(function (TestModel $model, $index) {
        $model
            ->relatedModels()->create(['name' => $model->name])
            ->nestedRelatedModels()->create(['name' => 'test'.$index]);
    });

    $this->relationFilterModel = new class extends TestModel
    {
        protected $table = 'test_models';

        public function related_models(): HasMany
        {
            return $this->hasMany(RelatedModel::class, 'test_model_id');
        }
    };
});

it('can filter related model property', function () {
    $models = createQueryFromFilterRequest([
        'relatedModels.name' => $this->models->first()->name,
    ])
        ->allowedFilters('relatedModels.name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter results based on the partial existence of a property in an array', function () {
    $results = createQueryFromFilterRequest([
        'relatedModels.nestedRelatedModels.name' => 'est0,est1',
    ])
        ->allowedFilters('relatedModels.nestedRelatedModels.name')
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([$this->models->get(0)->id, $this->models->get(1)->id]);
});

it('can filter models and return an empty collection', function () {
    $models = createQueryFromFilterRequest([
        'relatedModels.name' => 'None existing first name',
    ])
        ->allowedFilters('relatedModels.name')
        ->get();

    expect($models)->toHaveCount(0);
});

it('can filter related nested model property', function () {
    $models = createQueryFromFilterRequest([
        'relatedModels.nestedRelatedModels.name' => 'test',
    ])
        ->allowedFilters('relatedModels.nestedRelatedModels.name')
        ->get();

    expect($models)->toHaveCount(5);
});

it('can filter related model and related nested model property', function () {
    $models = createQueryFromFilterRequest([
        'relatedModels.name' => $this->models->first()->name,
        'relatedModels.nestedRelatedModels.name' => 'test',
    ])
        ->allowedFilters('relatedModels.name', 'relatedModels.nestedRelatedModels.name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter results based on the existence of a property in an array', function () {
    $testModels = TestModel::whereIn('id', [1, 2])->get();

    $results = createQueryFromFilterRequest([
        'relatedModels.id' => $testModels->map(function ($model) {
            return $model->relatedModels->pluck('id');
        })->flatten()->all(),
    ])
        ->allowedFilters(AllowedFilter::exact('relatedModels.id'))
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([1, 2]);
});

it('can filter and reject results by exact property', function () {
    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest([
        'relatedModels.nestedRelatedModels.name' => ' test ',
    ])
        ->allowedFilters(AllowedFilter::exact('relatedModels.nestedRelatedModels.name'))
        ->get();

    expect($modelsResult)->toHaveCount(0);
});

it('can disable exact filtering based on related model properties', function () {
    $addRelationConstraint = false;

    $sql = createQueryFromFilterRequest([
        'relatedModels.name' => $this->models->first()->name,
    ])
        ->allowedFilters(AllowedFilter::exact('relatedModels.name', null, $addRelationConstraint))
        ->toSql();

    expect($sql)->toContain('`relatedModels`.`name` = ');
});

it('can disable partial filtering based on related model properties', function () {
    $addRelationConstraint = false;

    $sql = createQueryFromFilterRequest([
        'relatedModels.name' => $this->models->first()->name,
    ])
        ->allowedFilters(AllowedFilter::partial('relatedModels.name', null, $addRelationConstraint))
        ->toSql();

    expect($sql)->toContain('LOWER(`relatedModels`.`name`) LIKE ?');
});

it('can disable operator filtering based on related model properties', function () {
    $addRelationConstraint = false;

    $sql = createQueryFromFilterRequest([
        'relatedModels.name' => $this->models->first()->name,
    ])
        ->allowedFilters(AllowedFilter::operator('relatedModels.name', FilterOperator::EQUAL, 'and', null, $addRelationConstraint))
        ->toSql();

    expect($sql)->toContain('`relatedModels`.`name` = ?');
});

it('can reuse related model filters without changing their SQL or results', function (string $type, string $property, string $value) {
    $filter = $type === 'operator'
        ? AllowedFilter::operator($property, FilterOperator::EQUAL, str_contains($value, ',') ? 'or' : 'and')
        : AllowedFilter::{$type}($property);

    $this->models->first()->relatedModels()->first()->nestedRelatedModels()->update(['name' => 'Reused filter value']);
    $this->models->first()->relatedModels()->update(['name' => 'Reused filter value']);

    $request = new Request([
        'filter' => [$property => $value],
    ]);

    $firstQuery = QueryBuilder::for($this->relationFilterModel::query(), $request)->allowedFilters($filter);
    $secondQuery = QueryBuilder::for($this->relationFilterModel::query(), $request)->allowedFilters($filter);
    $repeatedQuery = QueryBuilder::for($this->relationFilterModel::query(), $request)->allowedFilters($filter, $filter);

    expect($secondQuery->toSql())->toBe($firstQuery->toSql());
    expect($secondQuery->getBindings())->toBe($firstQuery->getBindings());
    expect($firstQuery->get()->pluck('id')->all())->toEqual([$this->models->first()->id]);
    expect($secondQuery->get()->pluck('id')->all())->toEqual([$this->models->first()->id]);
    expect($repeatedQuery->get()->pluck('id')->all())->toEqual([$this->models->first()->id]);
})->with([
    'exact', 'partial', 'operator', 'beginsWith', 'endsWith',
])->with([
    'related_models.name',
    'related_models.nestedRelatedModels.name',
])->with([
    'Reused filter value',
    'Reused filter value,Another value',
]);

it('can reuse a related model filter after it throws', function () {
    $filter = AllowedFilter::operator('related_models.name', FilterOperator::GREATER_THAN)->nullable();

    $invalidRequest = new Request(['filter' => ['related_models.name' => null]]);

    expect(fn () => QueryBuilder::for($this->relationFilterModel::query(), $invalidRequest)->allowedFilters($filter))
        ->toThrow(InvalidArgumentException::class, 'Illegal operator and value combination.');

    $request = new Request(['filter' => ['related_models.name' => '']]);
    $query = QueryBuilder::for($this->relationFilterModel::query(), $request)->allowedFilters($filter);

    expect($query->get()->pluck('id')->all())->toEqual($this->models->pluck('id')->all());
});
