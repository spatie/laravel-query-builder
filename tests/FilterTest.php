<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\RelationNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pest\Expectation;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\Enums\FilterOperator;
use Spatie\QueryBuilder\Exceptions\InvalidFilterQuery;
use Spatie\QueryBuilder\Exceptions\InvalidFilterValue;
use Spatie\QueryBuilder\Filters\Filter as CustomFilter;
use Spatie\QueryBuilder\Filters\Filter as FilterInterface;
use Spatie\QueryBuilder\Filters\FiltersExact;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\Tests\TestClasses\Models\NestedRelatedModel;
use Spatie\QueryBuilder\Tests\TestClasses\Models\RelatedModel;
use Spatie\QueryBuilder\Tests\TestClasses\Models\TestModel;

use function PHPUnit\Framework\assertObjectHasProperty;

beforeEach(function () {
    $this->models = TestModel::factory()->count(5)->create();
});

it('can filter models by partial property by default', function () {
    $models = createQueryFromFilterRequest([
        'name' => $this->models->first()->name,
    ])
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can use a custom filter query string parameter', function () {
    config(['query-builder.parameters.filter' => 'custom_filter']);

    $request = new Request([
        'custom_filter' => ['name' => $this->models->first()->name],
    ]);

    $models = QueryBuilder::for(TestModel::class, $request)
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can work without a general filter query string parameter configured', function () {
    config(['query-builder.parameters.filter' => null]);

    $request = new Request([
        'name' => $this->models->first()->name,
    ]);

    $models = QueryBuilder::for(TestModel::class, $request)
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter models by an array as filter value', function () {
    $models = createQueryFromFilterRequest([
        'name' => ['first' => $this->models->first()->name],
    ])
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter partially and case insensitive', function () {
    $models = createQueryFromFilterRequest([
        'name' => strtoupper($this->models->first()->name),
    ])
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter results based on the partial existence of a property in an array', function () {
    $model1 = TestModel::create(['name' => 'abcdef']);
    $model2 = TestModel::create(['name' => 'uvwxyz']);

    $results = createQueryFromFilterRequest([
        'name' => 'abc,xyz',
    ])
        ->allowedFilters('name')
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([$model1->id, $model2->id]);
});

it('ignores malformed related partial filter values and preserves valid siblings', function (array $value, array $expectedIds) {
    $this->models->first()->relatedModels()->create(['name' => 'Room0']);
    $this->models->get(1)->relatedModels()->create(['name' => 'Other']);

    $results = createQueryFromFilterRequest(['relatedModels.name' => $value])
        ->allowedFilters(AllowedFilter::partial('relatedModels.name'))
        ->orderBy('id')
        ->get();

    expect($results->modelKeys())->toBe($expectedIds);
})->with([
    'malformed only' => [[['x' => 1]], [1, 2, 3, 4, 5]],
    'valid sibling' => [[['x' => 1], 'Other'], [2]],
    'numeric zero sibling' => [[['x' => 1], 0], [1]],
    'empty values' => [['', null, false], [1, 2, 3, 4, 5]],
]);

it('can filter models and return an empty collection', function () {
    $models = createQueryFromFilterRequest([
        'name' => 'None existing first name',
    ])
        ->allowedFilters('name')
        ->get();

    expect($models)->toHaveCount(0);
});

it('can filter a custom base query with select', function () {
    $request = new Request([
        'filter' => ['name' => 'john'],
    ]);

    $queryBuilderSql = QueryBuilder::for(TestModel::select('id', 'name'), $request)
        ->allowedFilters('name', 'id')
        ->toSql();

    $expectedSql = TestModel::select('id', 'name')
        ->where(DB::raw('LOWER(`test_models`.`name`)'), 'LIKE', 'john')
        ->toSql();

    expect($queryBuilderSql)->toContain($expectedSql);
});

it('specifies escape character in supported databases', function (string $dbDriver) {
    if ($dbDriver === 'mariadb' && ! in_array('mariadb', DB::supportedDrivers())) {
        $this->markTestSkipped('mariadb driver not supported in the installed version of illuminate/database dependency');
    }

    $fakeConnection = "test_{$dbDriver}";

    DB::connectUsing($fakeConnection, [
        'driver' => $dbDriver,
        'database' => null,
    ]);

    DB::usingConnection($fakeConnection, function () use ($dbDriver) {

        $request = new Request([
            'filter' => ['name' => 'to_find'],
        ]);

        $queryBuilderSql = QueryBuilder::for(TestModel::select('id', 'name'), $request)
            ->allowedFilters('name', 'id')
            ->toSql();

        expect($queryBuilderSql)->when(in_array($dbDriver, ['sqlite', 'sqlsrv']), fn (
            Expectation $query
        ) => $query->toContain("ESCAPE '\'"));
        expect($queryBuilderSql)->when(in_array($dbDriver, ['mysql', 'mariadb', 'pgsql']), fn (
            Expectation $query
        ) => $query->not->toContain("ESCAPE '\'"));
    });
})->with(['sqlite', 'mysql', 'pgsql', 'sqlsrv', 'mariadb']);

it('can filter results based on the existence of a property in an array', function () {
    $results = createQueryFromFilterRequest([
        'id' => '1,2',
    ])
        ->allowedFilters(AllowedFilter::exact('id'))
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([1, 2]);
});

it('builds a partial filter with many values in linear time', function () {
    $value = implode(',', array_map(fn (int $i) => "value{$i}", range(1, 20000)));

    $start = hrtime(true);

    $query = createQueryFromFilterRequest(['name' => $value])
        ->allowedFilters('name')
        ->where('id', '>', 0);

    $elapsedSeconds = (hrtime(true) - $start) / 1e9;

    expect($query->getBindings())->toHaveCount(20001)
        ->and($query->getBindings()[19999])->toBe('%value20000%')
        ->and($query->getBindings()[20000])->toBe(0)
        ->and($elapsedSeconds)->toBeLessThan(2);
});

it('ignores empty values in an array partial filter', function () {
    $results = createQueryFromFilterRequest([
        'id' => '2,',
    ])
        ->allowedFilters(AllowedFilter::partial('id'))
        ->get();

    expect($results)->toHaveCount(1);
    expect($results->pluck('id')->all())->toEqual([2]);
});

it('ignores an empty array partial filter', function () {
    $results = createQueryFromFilterRequest([
        'id' => ',,',
    ])
        ->allowedFilters(AllowedFilter::partial('id'))
        ->get();

    expect($results)->toHaveCount(5);
});

test('falsy values are not ignored when applying a partial filter', function () {
    DB::enableQueryLog();

    createQueryFromFilterRequest([
        'id' => [0],
    ])
        ->allowedFilters(AllowedFilter::partial('id'))
        ->get();

    $this->assertQueryLogContains('select * from `test_models` where (LOWER(`test_models`.`id`) LIKE ?)');
});

test('falsy values are not ignored when applying a begins with filter', function () {
    DB::enableQueryLog();

    createQueryFromFilterRequest([
        'id' => [0],
    ])
        ->allowedFilters(AllowedFilter::beginsWith('id'))
        ->get();

    $this->assertQueryLogContains('select * from `test_models` where (`test_models`.`id` LIKE ?)');
});

test('falsy values are not ignored when applying a ends with filter', function () {
    DB::enableQueryLog();

    createQueryFromFilterRequest([
        'id' => [0],
    ])
        ->allowedFilters(AllowedFilter::endsWith('id'))
        ->get();

    $this->assertQueryLogContains('select * from `test_models` where (`test_models`.`id` LIKE ?)');
});

it('can filter partial using begins with', function () {
    TestModel::create([
        'name' => 'John Doe',
    ]);

    $models = createQueryFromFilterRequest(['name' => 'john'])
        ->allowedFilters(
            AllowedFilter::beginsWith('name'),
        );

    $models2 = createQueryFromFilterRequest(['name' => 'doe'])
        ->allowedFilters(
            AllowedFilter::beginsWith('name'),
        );

    expect($models->count())->toBe(1);
    expect($models2->count())->toBe(0);
});

it('can filter partial using ends with', function () {
    TestModel::create([
        'name' => 'John Doe',
    ]);

    $models = createQueryFromFilterRequest(['name' => 'doe'])
        ->allowedFilters(
            AllowedFilter::endsWith('name'),
        );

    $models2 = createQueryFromFilterRequest(['name' => 'john'])
        ->allowedFilters(
            AllowedFilter::endsWith('name'),
        );

    expect($models->count())->toBe(1);
    expect($models2->count())->toBe(0);
});

it('can filter and match results by exact property', function () {
    $testModel = TestModel::first();

    $models = TestModel::where('id', $testModel->id)
        ->get();

    $modelsResult = createQueryFromFilterRequest([
        'id' => $testModel->id,
    ])
        ->allowedFilters(AllowedFilter::exact('id'))
        ->get();

    expect($models)->toEqual($modelsResult, $models);
});

it('can filter and reject results by exact property', function () {
    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest([
        'name' => ' Testing ',
    ])
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($modelsResult)->toHaveCount(0);
});

it('can filter results by belongs to', function () {
    $relatedModel = RelatedModel::create(['name' => 'John Related Doe', 'test_model_id' => 0]);
    $nestedModel = NestedRelatedModel::create(['name' => 'John Nested Doe', 'related_model_id' => $relatedModel->id]);

    $modelsResult = createQueryFromFilterRequest(['relatedModel' => $relatedModel->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('relatedModel'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by belongs to no match', function () {
    $relatedModel = RelatedModel::create(['name' => 'John Related Doe', 'test_model_id' => 0]);
    $nestedModel = NestedRelatedModel::create(['name' => 'John Nested Doe', 'related_model_id' => $relatedModel->id + 1]);

    $modelsResult = createQueryFromFilterRequest(['relatedModel' => $relatedModel->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('relatedModel'))
        ->get();

    expect($modelsResult)->toHaveCount(0);
});

it('can filter results by belongs multiple', function () {
    $relatedModel1 = RelatedModel::create(['name' => 'John Related Doe 1', 'test_model_id' => 0]);
    $nestedModel1 = NestedRelatedModel::create(['name' => 'John Nested Doe 1', 'related_model_id' => $relatedModel1->id]);
    $relatedModel2 = RelatedModel::create(['name' => 'John Related Doe 2', 'test_model_id' => 0]);
    $nestedModel2 = NestedRelatedModel::create(['name' => 'John Nested Doe 2', 'related_model_id' => $relatedModel2->id]);

    $modelsResult = createQueryFromFilterRequest(['relatedModel' => $relatedModel1->id.','.$relatedModel2->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('relatedModel'))
        ->get();

    expect($modelsResult)->toHaveCount(2);
});

it('can filter results by belongs multiple with different internal name', function () {
    $relatedModel1 = RelatedModel::create(['name' => 'John Related Doe 1', 'test_model_id' => 0]);
    $nestedModel1 = NestedRelatedModel::create(['name' => 'John Nested Doe 1', 'related_model_id' => $relatedModel1->id]);
    $relatedModel2 = RelatedModel::create(['name' => 'John Related Doe 2', 'test_model_id' => 0]);
    $nestedModel2 = NestedRelatedModel::create(['name' => 'John Nested Doe 2', 'related_model_id' => $relatedModel2->id]);

    $modelsResult = createQueryFromFilterRequest(['testFilter' => $relatedModel1->id.','.$relatedModel2->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('testFilter', 'relatedModel'))
        ->get();

    expect($modelsResult)->toHaveCount(2);
});

it('can filter results by belongs multiple with different internal name and nested model', function () {
    $testModel1 = TestModel::create(['name' => 'John Test Doe 1']);
    $relatedModel1 = RelatedModel::create(['name' => 'John Related Doe 1', 'test_model_id' => $testModel1->id]);
    $nestedModel1 = NestedRelatedModel::create(['name' => 'John Nested Doe 1', 'related_model_id' => $relatedModel1->id]);
    $testModel2 = TestModel::create(['name' => 'John Test Doe 2']);
    $relatedModel2 = RelatedModel::create(['name' => 'John Related Doe 2', 'test_model_id' => $testModel2->id]);
    $nestedModel2 = NestedRelatedModel::create(['name' => 'John Nested Doe 2', 'related_model_id' => $relatedModel2->id]);

    $modelsResult = createQueryFromFilterRequest(['test_filter' => $testModel1->id.','.$testModel2->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('test_filter', 'relatedModel.testModel'))
        ->get();

    expect($modelsResult)->toHaveCount(2);
});

it('throws an exception when trying to filter by belongs to with an inexistent relation', function ($relationName, $exceptionClass) {
    $this->expectException($exceptionClass);

    $modelsResult = createQueryFromFilterRequest(['test_filter' => 1], RelatedModel::class)
        ->allowedFilters(AllowedFilter::belongsTo('test_filter', $relationName))
        ->get();

})->with([
    ['inexistentRelation', BadMethodCallException::class],
    ['testModel.inexistentRelation', BadMethodCallException::class], // existing 'testModel' belongsTo relation
    ['inexistentRelation.inexistentRelation', BadMethodCallException::class],
    ['getTable', RelationNotFoundException::class],
    ['testModel.getTable', RelationNotFoundException::class], // existing 'testModel' belongsTo relation
    ['getTable.getTable', RelationNotFoundException::class],
    ['nestedRelatedModels', RelationNotFoundException::class], // existing 'nestedRelatedModels' relation but not a belongsTo relation
    ['testModel.relatedModels', RelationNotFoundException::class], // existing 'testModel' belongsTo relation and existing 'relatedModels' relation but not a belongsTo relation
]);

it('can filter results by scope', function () {
    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['named' => 'John Testing Doe'])
        ->allowedFilters(AllowedFilter::scope('named'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by nested relation scope', function () {
    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $testModel->relatedModels()->create(['name' => 'John\'s Post']);

    $modelsResult = createQueryFromFilterRequest(['relatedModels.named' => 'John\'s Post'])
        ->allowedFilters(AllowedFilter::scope('relatedModels.named'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by type hinted scope', function () {
    TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['user' => 1])
        ->allowedFilters(AllowedFilter::scope('user'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by type hinted Laravel 12 style scope', function () {
    TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['userNewStyle' => 1])
        ->allowedFilters(AllowedFilter::scope('userNewStyle'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
})->skip(! class_exists('Illuminate\Database\Eloquent\Attributes\Scope'));

it('can filter results by regular and type hinted scope', function () {
    TestModel::create(['id' => 1000, 'name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['user_info' => ['id' => '1000', 'name' => 'John Testing Doe']])
        ->allowedFilters(AllowedFilter::scope('user_info'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('throws an invalid filter value exception when a type hinted scope value is missing', function () {
    createQueryFromFilterRequest(['named_user' => 'John Testing Doe'])
        ->allowedFilters(AllowedFilter::scope('named_user'))
        ->get();
})->throws(InvalidFilterValue::class);

it('resolves the model after a scalar scope parameter', function () {
    $matchingModel = TestModel::create(['name' => 'John Testing Doe']);
    TestModel::create(['name' => 'John Testing Doe']);

    $models = createQueryFromFilterRequest(['named_user' => ['John Testing Doe', $matchingModel->id]])
        ->allowedFilters(AllowedFilter::scope('named_user'))
        ->get();

    expect($models->modelKeys())->toBe([$matchingModel->id]);
});

it('can filter results by scope with multiple parameters', function () {
    Carbon::setTestNow(Carbon::parse('2016-05-05'));

    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['created_between' => '2016-01-01,2017-01-01'])
        ->allowedFilters(AllowedFilter::scope('created_between'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by scope with multiple parameters in an associative array', function () {
    Carbon::setTestNow(Carbon::parse('2016-05-05'));

    $testModel = TestModel::create(['name' => 'John Testing Doe']);

    $modelsResult = createQueryFromFilterRequest(['created_between' => ['start' => '2016-01-01', 'end' => '2017-01-01']])
        ->allowedFilters(AllowedFilter::scope('created_between'))
        ->get();

    expect($modelsResult)->toHaveCount(1);
});

it('can filter results by a custom filter class', function () {
    $testModel = $this->models->first();

    $filterClass = new class implements FilterInterface
    {
        public function __invoke(Builder $query, mixed $value, string $property): void
        {
            $query->where('name', $value);
        }
    };

    $modelResult = createQueryFromFilterRequest([
        'custom_name' => $testModel->name,
    ])
        ->allowedFilters(AllowedFilter::custom('custom_name', $filterClass))
        ->first();

    expect($modelResult->id)->toEqual($testModel->id);
});

it('can allow multiple filters', function () {
    $model1 = TestModel::create(['name' => 'abcdef']);
    $model2 = TestModel::create(['name' => 'abcdef']);

    $results = createQueryFromFilterRequest([
        'name' => 'abc',
    ])
        ->allowedFilters('name', AllowedFilter::exact('id'))
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([$model1->id, $model2->id]);
});

it('can allow multiple filters as an array', function () {
    $model1 = TestModel::create(['name' => 'abcdef']);
    $model2 = TestModel::create(['name' => 'abcdef']);

    $results = createQueryFromFilterRequest([
        'name' => 'abc',
    ])
        ->allowedFilters(...['name', AllowedFilter::exact('id')])
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([$model1->id, $model2->id]);
});

it('can allow multiple filters as nested array', function () {
    $model1 = TestModel::create(['name' => 'abcdef']);
    $model2 = TestModel::create(['name' => 'abcdef']);

    $results = createQueryFromFilterRequest([
        'name' => 'abc',
    ])
        ->allowedFilters('name', AllowedFilter::exact('id'))
        ->get();

    expect($results)->toHaveCount(2);
    expect($results->pluck('id')->all())->toEqual([$model1->id, $model2->id]);
});

it('can filter by multiple filters', function () {
    $model1 = TestModel::create(['name' => 'abcdef']);
    $model2 = TestModel::create(['name' => 'abcdef']);

    $results = createQueryFromFilterRequest([
        'name' => 'abc',
        'id' => "1,{$model1->id}",
    ])
        ->allowedFilters('name', AllowedFilter::exact('id'))
        ->get();

    expect($results)->toHaveCount(1);
    expect($results->pluck('id')->all())->toEqual([$model1->id]);
});

it('guards against invalid filters', function () {
    $this->expectException(InvalidFilterQuery::class);

    createQueryFromFilterRequest(['name' => 'John'])
        ->allowedFilters('id');
});

it('does not throw invalid filter exception when disable in config', function () {
    config(['query-builder.disable_invalid_filter_query_exception' => true]);

    createQueryFromFilterRequest(['name' => 'John'])
        ->allowedFilters('id');

    expect(true)->toBeTrue();
});

it('rejects a disabled filter alias and omits it from the allowed filters', function () {
    try {
        createQueryFromFilterRequest(['name' => 'John', 'pay' => '100'])
            ->allowedFilters(AllowedFilter::exact('pay', 'salary')->disable(), 'name');

        $this->fail('Expected an invalid filter query exception.');
    } catch (InvalidFilterQuery $exception) {
        expect($exception->unknownFilters->values()->all())->toBe(['pay'])
            ->and($exception->allowedFilters->all())->toBe(['name']);
    }
});

it('ignores a requested disabled filter when invalid filter exceptions are disabled', function () {
    config(['query-builder.disable_invalid_filter_query_exception' => true]);

    $match = TestModel::factory()->create(['name' => 'John', 'salary' => 200]);
    TestModel::factory()->create(['name' => 'Jane', 'salary' => 100]);

    $results = createQueryFromFilterRequest(['name' => 'John', 'salary' => '100'])
        ->allowedFilters(AllowedFilter::exact('salary')->disable(), 'name')
        ->get();

    expect($results->modelKeys())->toBe([$match->id]);
});

it('applies a filter only when its disabling condition is false', function (bool $disabled) {
    $match = TestModel::factory()->create(['name' => 'John']);
    TestModel::factory()->create(['name' => 'Jane']);

    $filter = AllowedFilter::exact('name')->disable($disabled);
    $query = createQueryFromFilterRequest(['name' => 'John']);

    expect($filter->isDisabled())->toBe($disabled);

    if ($disabled) {
        expect(fn () => $query->allowedFilters($filter))->toThrow(InvalidFilterQuery::class);

        return;
    }

    expect($query->allowedFilters($filter)->get()->modelKeys())->toBe([$match->id]);
})->with([true, false]);

it('skips the default of an unrequested disabled filter and restores it when re-enabled', function () {
    $match = TestModel::factory()->create(['name' => 'John']);
    $modelCount = TestModel::count();

    $filter = AllowedFilter::exact('name')->default('John');

    expect($filter->isDisabled())->toBeFalse()
        ->and($filter->disable())->toBe($filter)
        ->and(createQueryFromFilterRequest([])->allowedFilters($filter)->count())->toBe($modelCount)
        ->and($filter->disable(false))->toBe($filter)
        ->and($filter->isDisabled())->toBeFalse()
        ->and(createQueryFromFilterRequest([])->allowedFilters($filter)->get()->modelKeys())->toBe([$match->id]);
});

it('can create a custom filter with an instantiated filter', function () {
    $customFilter = new class('test1') implements CustomFilter
    {
        /** @var string */
        protected $filter;

        public function __construct(string $filter)
        {
            $this->filter = $filter;
        }

        public function __invoke(Builder $query, mixed $value, string $property): void {}
    };

    TestModel::create(['name' => 'abcdef']);

    $results = createQueryFromFilterRequest([
        '*' => '*',
    ])
        ->allowedFilters('name', AllowedFilter::custom('*', $customFilter))
        ->get();

    $this->assertNotEmpty($results);
});

test('an invalid filter query exception contains the unknown and allowed filters', function () {
    $exception = new InvalidFilterQuery(collect(['unknown filter']), collect(['allowed filter']));

    expect($exception->unknownFilters->all())->toEqual(['unknown filter']);
    expect($exception->allowedFilters->all())->toEqual(['allowed filter']);
});

it('allows for adding ignorable values', function () {
    $shouldBeIgnored = ['', '-1', null, 'ignored_string', 'another_ignored_string'];

    $filter = AllowedFilter::exact('name')->ignore($shouldBeIgnored[0]);
    $filter
        ->ignore($shouldBeIgnored[1], $shouldBeIgnored[2])
        ->ignore([$shouldBeIgnored[3], $shouldBeIgnored[4]]);

    $valuesIgnoredByFilter = $filter->getIgnored();

    expect(sort($valuesIgnoredByFilter))->toEqual(sort($shouldBeIgnored));
});

it('should not apply a filter if the supplied value is ignored', function () {
    $models = createQueryFromFilterRequest([
        'name' => '-1',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('-1'))
        ->get();

    expect($models)->toHaveCount(TestModel::count());
});

it('should apply the filter on the subset of allowed values', function () {
    TestModel::create(['name' => 'John Doe']);
    TestModel::create(['name' => 'John Deer']);

    $models = createQueryFromFilterRequest([
        'name' => 'John Deer,John Doe',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('John Doe'))
        ->get();

    expect($models)->toHaveCount(1);
});

it('should apply the filter on the subset of allowed values regardless of the keys order', function () {
    TestModel::create(['id' => 6, 'name' => 'John Doe']);
    TestModel::create(['id' => 7, 'name' => 'John Deer']);

    $models = createQueryFromFilterRequest([
        'id' => [7, 6],
    ])
        ->allowedFilters(AllowedFilter::exact('id')->ignore(6))
        ->get();

    expect($models)->toHaveCount(1);
});

it('should remove ignored values from a multi value filter instead of replacing them with null', function () {
    $query = createQueryFromFilterRequest([
        'name' => 'John Doe,John Deer',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('John Doe'));

    expect($query->toSql())->toContain('in (?)')
        ->and($query->getBindings())->toEqual(['John Deer']);
});

it('should not apply a filter when every value of a multi value filter is ignored', function () {
    $query = createQueryFromFilterRequest([
        'name' => ',,',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore(''));

    expect($query->toSql())->not->toContain('where')
        ->and($query->get())->toHaveCount(TestModel::count());
});

it('should not apply a nullable filter when the supplied scalar value is ignored', function () {
    $query = createQueryFromFilterRequest([
        'name' => 'John Doe',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('John Doe')->nullable());

    expect($query->toSql())->not->toContain('where');
});

it('should not apply a nullable filter when null is ignored', function () {
    $query = createQueryFromFilterRequest([
        'name' => null,
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore(null)->nullable());

    expect($query->toSql())->not->toContain('where');
});

it('does not take a boolean filter value for an ignored null, empty string or other string', function (string $requestValue, bool $expected, mixed $ignored) {
    $query = createQueryFromFilterRequest([
        'name' => $requestValue,
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore($ignored));

    expect($query->toSql())->toContain('where')
        ->and($query->getBindings())->toEqual([$expected]);
})->with([
    'false with null ignored' => ['false', false, null],
    'false with an empty string ignored' => ['false', false, ''],
    'true with a string ignored' => ['true', true, 'any'],
]);

it('ignores true and false given as strings', function (string $requestValue) {
    $query = createQueryFromFilterRequest([
        'name' => $requestValue,
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('true', 'false'));

    expect($query->toSql())->not->toContain('where');
})->with(['true', 'false']);

it('matches ignored request and default values without coercing booleans', function (mixed $value, array $ignored, array $expectedValues, bool $useDefault) {
    $receivedValues = [];

    $filter = AllowedFilter::callback('conditions', function ($query, $value) use (&$receivedValues) {
        $receivedValues[] = $value;
    })->ignore($ignored)->nullable();

    if ($useDefault) {
        $filter->default($value);
    }

    createQueryFromFilterRequest($useDefault ? [] : ['conditions' => $value])
        ->allowedFilters($filter);

    expect($receivedValues)->toBe($expectedValues);
})->with([
    'false survives null and empty string' => [false, [null, ''], [false]],
    'true survives unrelated strings' => [true, ['any'], [true]],
    'false survives numeric zero' => [false, [0, '0'], [false]],
    'true survives numeric one' => [true, [1, '1'], [true]],
    'false is explicitly ignored' => [false, [false], []],
    'true is explicitly ignored' => [true, [true], []],
    'false matches its string' => [false, ['false'], []],
    'true matches its string' => [true, ['true'], []],
    'opposite boolean is retained' => [false, [true, 'true'], [false]],
    'list removes only ignored values' => [[false, null, true, 'any'], [null, 'any'], [[false, true]]],
    'list of ignored booleans is skipped' => [[false, true], ['false', true], []],
    'nested arrays preserve keys and boolean values' => [
        ['keep' => ['inactive' => false, 'active' => true, 'skip' => 'any'], 'skip' => ['any']],
        ['any'],
        [['keep' => ['inactive' => false, 'active' => true]]],
    ],
    'numeric strings still match loosely' => ['6', [6], []],
    'non-boolean strings still match ignored booleans loosely' => ['any', [true], []],
    'numeric values still match ignored booleans loosely' => [0, [false], []],
    'null still matches ignored false loosely' => [null, [false], []],
    'comma-separated strings still match loosely after splitting' => ['6,7', [6], [['7']]],
])->with(['request' => false, 'default' => true]);

it('filters boolean records when unrelated values are ignored', function (string $requestValue, mixed $ignored, bool $expected) {
    TestModel::query()->update(['is_visible' => ! $expected]);
    $matchingModel = TestModel::factory()->create(['is_visible' => $expected]);

    $models = createQueryFromFilterRequest(['is_visible' => $requestValue])
        ->allowedFilters(AllowedFilter::exact('is_visible')->ignore($ignored)->default(! $expected))
        ->get();

    expect($models->modelKeys())->toBe([$matchingModel->id]);
})->with([
    'inactive with null ignored' => ['false', null, false],
    'inactive with empty string ignored' => ['false', '', false],
    'active with unrelated string ignored' => ['true', 'any', true],
]);

it('should not apply a nullable filter when every value of a multi value filter is ignored', function () {
    $query = createQueryFromFilterRequest([
        'name' => 'John Doe,John Doe',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('John Doe')->nullable());

    expect($query->toSql())->not->toContain('where');
});

it('should apply the filter on the subset of allowed values regardless of the values order', function () {
    TestModel::create(['name' => 'Tom']);
    TestModel::create(['name' => 'Jim']);

    $bindingsForFirstOrder = createQueryFromFilterRequest([
        'name' => 'Tom,Jim',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('Tom'))
        ->getBindings();

    $bindingsForSecondOrder = createQueryFromFilterRequest([
        'name' => 'Jim,Tom',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->ignore('Tom'))
        ->getBindings();

    expect($bindingsForFirstOrder)->toEqual(['Jim'])
        ->and($bindingsForSecondOrder)->toEqual(['Jim']);
});

it('should remove ignored values from a nested array filter value', function () {
    $receivedValue = null;

    createQueryFromFilterRequest([
        'conditions' => [
            ['John Doe', 'John Deer'],
            ['John Doe'],
        ],
    ])
        ->allowedFilters(
            AllowedFilter::callback('conditions', function ($query, $value) use (&$receivedValue) {
                $receivedValue = $value;
            })->ignore('John Doe')
        )
        ->get();

    expect($receivedValue)->toEqual([['John Deer']]);
});

it('should keep the keys of an associative filter value when removing ignored values', function () {
    $receivedValue = null;

    createQueryFromFilterRequest([
        'created_between' => ['start' => '2016-01-01', 'end' => 'ignore_me'],
    ])
        ->allowedFilters(
            AllowedFilter::callback('created_between', function ($query, $value) use (&$receivedValue) {
                $receivedValue = $value;
            })->ignore('ignore_me')
        )
        ->get();

    expect($receivedValue)->toEqual(['start' => '2016-01-01']);
});

it('should keep null values inside an array filter value for a nullable filter', function () {
    $query = createQueryFromFilterRequest([
        'name' => [null, 'John Deer'],
    ])
        ->allowedFilters(AllowedFilter::exact('name')->nullable());

    expect($query->getBindings())->toEqual([null, 'John Deer']);
});

it('can take an argument for custom column name resolution', function () {
    $filter = AllowedFilter::custom('property_name', new FiltersExact, 'property_column_name');

    expect($filter)->toBeInstanceOf(AllowedFilter::class);
    assertObjectHasProperty('internalName', $filter);
});

it('sets property column name to property name by default', function () {
    $filter = AllowedFilter::custom('property_name', new FiltersExact);

    expect($filter->getInternalName())->toEqual($filter->getName());
});

it('resolves queries using property column name', function () {
    $filter = AllowedFilter::custom('nickname', new FiltersExact, 'name');

    TestModel::create(['name' => 'abcdef']);

    $models = createQueryFromFilterRequest([
        'nickname' => 'abcdef',
    ])
        ->allowedFilters($filter)
        ->get();

    expect($models)->toHaveCount(1);
});

it('can filter using boolean flags', function () {
    TestModel::query()->update(['is_visible' => true]);
    $filter = AllowedFilter::exact('is_visible');

    $models = createQueryFromFilterRequest(['is_visible' => 'false'])
        ->allowedFilters($filter)
        ->get();

    expect($models)->toHaveCount(0);
    expect(TestModel::all()->count())->toBeGreaterThan(0);
});

it('should apply a default filter value if nothing in request', function () {
    TestModel::create(['name' => 'UniqueJohn Doe']);
    TestModel::create(['name' => 'UniqueJohn Deer']);

    $models = createQueryFromFilterRequest([])
        ->allowedFilters(AllowedFilter::partial('name')->default('UniqueJohn'))
        ->get();

    expect($models->count())->toEqual(2);
});

it('does not apply default filter when filter exists and default is set', function () {
    TestModel::create(['name' => 'UniqueJohn UniqueDoe']);
    TestModel::create(['name' => 'UniqueJohn Deer']);

    $models = createQueryFromFilterRequest([
        'name' => 'UniqueDoe',
    ])
        ->allowedFilters(AllowedFilter::partial('name')->default('UniqueJohn'))
        ->get();

    expect($models->count())->toEqual(1);
});

it('should apply a null default filter value if nothing in request', function () {
    TestModel::create(['name' => 'UniqueJohn Doe']);
    TestModel::create(['name' => null]);

    $models = createQueryFromFilterRequest([])
        ->allowedFilters(AllowedFilter::exact('name')->default(null))
        ->get();

    expect($models->count())->toEqual(1);
});

it('does not apply default filter when filter exists and default null is set', function () {
    TestModel::create(['name' => null]);
    TestModel::create(['name' => 'UniqueJohn Deer']);

    $models = createQueryFromFilterRequest([
        'name' => 'UniqueJohn Deer',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->default(null))
        ->get();

    expect($models->count())->toEqual(1);
});

it('should apply a nullable filter when filter exists and is null', function () {
    DB::enableQueryLog();

    TestModel::create(['name' => null]);
    TestModel::create(['name' => 'UniqueJohn Deer']);

    $models = createQueryFromFilterRequest([
        'name' => null,
    ])
        ->allowedFilters(AllowedFilter::exact('name')->nullable())
        ->get();

    $this->assertQueryLogContains('select * from `test_models` where `test_models`.`name` is null');
    expect($models->count())->toEqual(1);
});

it('should apply a nullable filter when filter exists and is set', function () {
    TestModel::create(['name' => null]);
    TestModel::create(['name' => 'UniqueJohn Deer']);

    $models = createQueryFromFilterRequest([
        'name' => 'UniqueJohn Deer',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->nullable())
        ->get();

    expect($models->count())->toEqual(1);
});

it('should filter by query parameters if a default value is set and unset afterwards', function () {
    TestModel::create(['name' => 'John Doe']);

    $filterWithDefault = AllowedFilter::exact('name')->default('some default value');
    $models = createQueryFromFilterRequest([
        'name' => 'John Doe',
    ])
        ->allowedFilters($filterWithDefault->unsetDefault())
        ->get();

    expect($models->count())->toEqual(1);
});

it('should not filter at all if a default value is set and unset afterwards', function () {
    $filterWithDefault = AllowedFilter::exact('name')->default('some default value');
    $models = createQueryFromFilterRequest([])
        ->allowedFilters($filterWithDefault->unsetDefault())
        ->get();

    expect($models->count())->toEqual(5);
});

it('should apply a filter with a multi-dimensional array value', function () {
    TestModel::create(['name' => 'John Doe']);

    $models = createQueryFromFilterRequest(['conditions' => [[
        'attribute' => 'name',
        'operator' => '=',
        'value' => 'John Doe',
    ]]])
        ->allowedFilters(AllowedFilter::callback('conditions', function ($query, $conditions) {
            foreach ($conditions as $condition) {
                $query->where(
                    $condition['attribute'],
                    $condition['operator'],
                    $condition['value']
                );
            }
        }))
        ->get();

    expect($models->count())->toEqual(1);
});

it('can override the array value delimiter via config', function () {
    TestModel::create(['name' => '>XZII/Q1On']);
    TestModel::create(['name' => 'h4S4MG3(+>azv4z/I<o>']);

    // First use default delimiter
    $models = createQueryFromFilterRequest([
        'ref_id' => 'h4S4MG3(+>azv4z/I<o>,>XZII/Q1On',
    ])
        ->allowedFilters(AllowedFilter::exact('ref_id', 'name', true))
        ->get();
    expect($models->count())->toEqual(2);

    // Custom delimiter via config
    config()->set('query-builder.delimiter', '|');
    $models = createQueryFromFilterRequest([
        'ref_id' => 'h4S4MG3(+>azv4z/I<o>|>XZII/Q1On',
    ])
        ->allowedFilters(AllowedFilter::exact('ref_id', 'name', true))
        ->get();
    expect($models->count())->toEqual(2);

    // Custom delimiter via config, but default delimiter in request
    $models = createQueryFromFilterRequest([
        'ref_id' => 'h4S4MG3(+>azv4z/I<o>,>XZII/Q1On',
    ])
        ->allowedFilters(AllowedFilter::exact('ref_id', 'name', true))
        ->get();
    expect($models->count())->toEqual(0);

    // Reset delimiter
    config()->set('query-builder.delimiter', ',');
});

it('can set a per-filter delimiter using the delimiter method', function () {
    TestModel::create(['name' => 'value_one']);
    TestModel::create(['name' => 'value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one|value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->delimiter('|'))
        ->get();

    expect($models->count())->toEqual(2);
});

it('per-filter delimiter does not affect other filters', function () {
    TestModel::create(['name' => 'foo,bar', 'full_name' => 'baz']);

    // name uses | as delimiter, so "foo,bar" is NOT split and matches as-is
    // full_name uses default comma delimiter, so "baz" matches normally
    $models = createQueryFromFilterRequest([
        'name' => 'foo,bar',
        'full_name' => 'baz',
    ])
        ->allowedFilters(
            AllowedFilter::exact('name')->delimiter('|'),
            AllowedFilter::exact('full_name'),
        )
        ->get();

    expect($models->count())->toEqual(1);
    expect($models->first()->name)->toEqual('foo,bar');
});

it('can disable delimiter splitting with an empty string delimiter', function () {
    TestModel::create(['name' => 'value_one,value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one,value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->delimiter(''))
        ->get();

    expect($models->count())->toEqual(1);
    expect($models->first()->name)->toEqual('value_one,value_two');
});

it('can disable filter delimiter splitting globally via config', function () {
    config()->set('query-builder.filter_value_splitting_enabled', false);

    TestModel::create(['name' => 'value_one,value_two']);
    TestModel::create(['name' => 'value_one']);
    TestModel::create(['name' => 'value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one,value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models->sole()->name)->toEqual('value_one,value_two');
});

it('can re-enable filter delimiter splitting globally', function () {
    config()->set('query-builder.filter_value_splitting_enabled', false);
    config()->set('query-builder.filter_value_splitting_enabled', true);

    TestModel::create(['name' => 'value_one']);
    TestModel::create(['name' => 'value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one,value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models->count())->toEqual(2);
});

it('uses a per-filter delimiter when the global filter delimiter is disabled', function () {
    config()->set('query-builder.filter_value_splitting_enabled', false);

    TestModel::create(['name' => 'value_one']);
    TestModel::create(['name' => 'value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one|value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->delimiter('|'))
        ->get();

    expect($models->count())->toEqual(2);
});

it('uses the config delimiter as the default for filters', function () {
    config()->set('query-builder.delimiter', '|');

    TestModel::create(['name' => 'value_one']);
    TestModel::create(['name' => 'value_two']);

    $models = createQueryFromFilterRequest([
        'name' => 'value_one|value_two',
    ])
        ->allowedFilters(AllowedFilter::exact('name'))
        ->get();

    expect($models->count())->toEqual(2);

    config()->set('query-builder.delimiter', ',');
});

it('per-filter delimiter overrides the config delimiter', function () {
    config()->set('query-builder.delimiter', '|');

    TestModel::create(['name' => 'one,two']);

    $models = createQueryFromFilterRequest([
        'name' => 'one,two',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->delimiter(','))
        ->get();

    // The filter uses comma as delimiter, so "one,two" becomes ["one", "two"]
    expect($models->count())->toEqual(0);

    // Now test that it matches when not split
    $models = createQueryFromFilterRequest([
        'name' => 'one,two',
    ])
        ->allowedFilters(AllowedFilter::exact('name')->delimiter(''))
        ->get();

    expect($models->count())->toEqual(1);

    config()->set('query-builder.delimiter', ',');
});

it('can filter name with equal operator filter', function () {
    TestModel::create(['name' => 'John Doe']);

    $results = createQueryFromFilterRequest([
        'name' => 'John Doe',
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::EQUAL))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter name with not equal operator filter', function () {
    TestModel::create(['name' => 'John Doe']);

    $results = createQueryFromFilterRequest([
        'name' => 'John Doe',
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::NOT_EQUAL))
        ->get();

    expect($results)->toHaveCount(5);
});

it('can filter salary with greater than operator filter', function () {
    TestModel::create(['salary' => 5000]);

    $results = createQueryFromFilterRequest([
        'salary' => 3000,
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::GREATER_THAN))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter salary with less than operator filter', function () {
    TestModel::create(['salary' => 5000]);

    $results = createQueryFromFilterRequest([
        'salary' => 7000,
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::LESS_THAN))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter salary with greater than or equal operator filter', function () {
    TestModel::create(['salary' => 5000]);

    $results = createQueryFromFilterRequest([
        'salary' => 3000,
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::GREATER_THAN_OR_EQUAL))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter salary with less than or equal operator filter', function () {
    TestModel::create(['salary' => 5000]);

    $results = createQueryFromFilterRequest([
        'salary' => 7000,
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::LESS_THAN_OR_EQUAL))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter array of names with equal operator filter', function () {
    TestModel::create(['name' => 'John Doe']);
    TestModel::create(['name' => 'Max Doe']);

    $results = createQueryFromFilterRequest([
        'name' => 'John Doe,Max Doe',
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::EQUAL, 'or'))
        ->get();

    expect($results)->toHaveCount(2);
});

it('can filter salary with dynamic operator filter', function () {
    TestModel::create(['salary' => 5000]);
    TestModel::create(['salary' => 2000]);

    $results = createQueryFromFilterRequest([
        'salary' => '>2000',
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::DYNAMIC))
        ->get();

    expect($results)->toHaveCount(1);
});

it('can filter salary with dynamic array operator filter', function () {
    TestModel::create(['salary' => 1000]);
    TestModel::create(['salary' => 2000]);
    TestModel::create(['salary' => 3000]);
    TestModel::create(['salary' => 4000]);

    $results = createQueryFromFilterRequest([
        'salary' => '>1000,<4000',
    ])
        ->allowedFilters(AllowedFilter::operator('salary', FilterOperator::DYNAMIC))
        ->get();

    expect($results)->toHaveCount(2);
});

it('can filter with dynamic operator filter when value contains an equals sign', function (string $filterValue, string $name) {
    TestModel::create(['name' => $name]);
    TestModel::create(['name' => substr($name, 1)]);

    $results = createQueryFromFilterRequest([
        'name' => $filterValue,
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::DYNAMIC))
        ->get();

    expect($results)->toHaveCount(1);
    expect($results->first()->name)->toBe($name);
})->with([
    'implicit equality' => ['key=value', 'key=value'],
    'explicit equality' => ['=key=value', 'key=value'],
    'base64 padding' => ['a2V5==', 'a2V5=='],
    'URL query string' => ['https://example.com?key=value', 'https://example.com?key=value'],
]);

it('can filter with nullable operator filter when value is null', function () {
    TestModel::create(['name' => null, 'salary' => 1000]);
    TestModel::create(['name' => 'John', 'salary' => 2000]);

    $results = createQueryFromFilterRequest([
        'name' => null,
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::EQUAL)->nullable())
        ->get();

    expect($results)->toHaveCount(1);
    expect($results->first()->name)->toBeNull();
});

it('can filter with dynamic operator filter when value is empty string', function () {
    TestModel::create(['name' => null, 'salary' => 1000]);
    TestModel::create(['name' => 'John', 'salary' => 2000]);

    $results = createQueryFromFilterRequest([
        'name' => '',
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::DYNAMIC)->nullable())
        ->get();

    expect($results)->toHaveCount(1);
    expect($results->first()->name)->toBeNull();
});

it('can filter with not-equal dynamic operator filter when value is empty after operator', function () {
    TestModel::create(['name' => null, 'salary' => 1000]);
    TestModel::create(['name' => 'John', 'salary' => 2000]);

    $results = createQueryFromFilterRequest([
        'name' => '<>',
    ])
        ->allowedFilters(AllowedFilter::operator('name', FilterOperator::DYNAMIC)->nullable())
        ->get();

    // Empty value after <> produces IS NOT NULL: null-name model excluded, named model included
    expect($results->pluck('name')->contains(null))->toBeFalse();
    expect($results->where('salary', 2000)->first()?->name)->toBe('John');
});

it('throws RelationNotFoundException when the relation method exists but does not return an Eloquent Relation', function () {
    $ModelWithNonRelationMethod = new class extends TestModel
    {
        protected $table = 'test_models';

        public function nonRelationMethod()
        {
            return new stdClass;
        }
    };

    $ModelWithNonRelationMethod::create(['name' => 'test_user']);

    $request = new Request([
        'filter' => ['author' => '1'],
    ]);

    QueryBuilder::for($ModelWithNonRelationMethod::query(), $request)
        ->allowedFilters(AllowedFilter::belongsTo('author', 'nonRelationMethod'))
        ->get();
})->throws(RelationNotFoundException::class);

it('resolves model bindings on the related model for nested scope filters', function () {
    $parent = TestModel::create(['name' => 'parent']);
    $relatedModel = $parent->relatedModels()->create(['name' => 'related']);
    $matchingModel = $relatedModel->nestedRelatedModels()->create(['name' => 'matching']);
    $parent->relatedModels()->create(['name' => 'other'])
        ->nestedRelatedModels()->create(['name' => 'other']);

    $models = createQueryFromFilterRequest(['relatedModel.matching' => $relatedModel->id], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::scope('relatedModel.matching'))
        ->get();

    expect($models->modelKeys())->toBe([$matchingModel->id]);
});

it('rejects missing model bindings on nested scope filters', function () {
    createQueryFromFilterRequest(['relatedModel.matching' => 999], NestedRelatedModel::class)
        ->allowedFilters(AllowedFilter::scope('relatedModel.matching'))
        ->get();
})->throws(InvalidFilterValue::class);

it('resolves matching scope names on the related model instead of the parent', function () {
    $model = TestModel::create(['name' => 'parent']);
    $related = $model->relatedModels()->create(['name' => 'related']);
    TestModel::create(['name' => 'other'])->relatedModels()->create(['name' => 'other']);

    $models = createQueryFromFilterRequest(['relatedModels.matching' => $related->id])
        ->allowedFilters(AllowedFilter::scope('relatedModels.matching'))
        ->get();

    expect($models->modelKeys())->toBe([$model->id]);
});

it('resolves model bindings on deeply nested relation scopes', function () {
    $model = TestModel::create(['name' => 'parent']);
    $related = $model->relatedModels()->create(['name' => 'related']);
    $related->nestedRelatedModels()->create(['name' => 'nested']);
    TestModel::create(['name' => 'other'])
        ->relatedModels()->create(['name' => 'other'])
        ->nestedRelatedModels()->create(['name' => 'other nested']);

    $models = createQueryFromFilterRequest(['relatedModels.nestedRelatedModels.relatedModel.matching' => $related->id])
        ->allowedFilters(AllowedFilter::scope('relatedModels.nestedRelatedModels.relatedModel.matching'))
        ->get();

    expect($models->modelKeys())->toBe([$model->id]);
});
