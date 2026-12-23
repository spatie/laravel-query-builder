<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\Exceptions\InvalidFieldQuery;
use Spatie\QueryBuilder\Exceptions\UnknownIncludedFieldsQuery;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\Tests\TestClasses\Models\RelatedModel;
use Spatie\QueryBuilder\Tests\TestClasses\Models\TestModel;

beforeEach(function () {
    $this->model = TestModel::factory()->create();

    $this->modelTableName = $this->model->getTable();
});

it('fetches all columns if no field was requested', function () {
    $query = QueryBuilder::for(TestModel::class)->toSql();

    $expected = TestModel::query()->toSql();

    expect($query)->toEqual($expected);
});

it('fetches all columns if no field was requested but allowed fields were specified', function () {
    $query = QueryBuilder::for(TestModel::class)->allowedFields('id', 'name')->toSql();

    $expected = TestModel::query()->toSql();

    expect($query)->toEqual($expected);
});

it('replaces selected array columns on the query', function () {
    $query = createQueryFromFieldRequest(['test_models' => 'name,id'])
        ->select(['id', 'is_visible'])
        ->allowedFields('name', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
    $this->assertStringNotContainsString('is_visible', $expected);
});

it('replaces selected string columns on the query', function () {
    $query = createQueryFromFieldRequest('name,id')
        ->select(['id', 'is_visible'])
        ->allowedFields('name', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
    $this->assertStringNotContainsString('is_visible', $expected);
});

it('can fetch specific array columns', function () {
    $query = createQueryFromFieldRequest(['test_models' => 'name,id'])
        ->allowedFields('name', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
});

it('can fetch specific string columns', function () {
    $query = createQueryFromFieldRequest('name,id')
        ->allowedFields('name', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
});

it('can fetch specific string columns jsonApi Format', function () {
    config(['query-builder.convert_field_names_to_snake_case' => true]);
    config(['query-builder.convert_relation_table_name_strategy' => 'camelCase']);

    $query = createQueryFromFieldRequest('firstName,id')
        ->allowedFields('firstName', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.first_name", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
});

it('wont fetch a specific array column if its not allowed', function () {
    $query = createQueryFromFieldRequest(['test_models' => 'random-column'])->toSql();

    $expected = TestModel::query()->toSql();

    expect($query)->toEqual($expected);
});

it('wont fetch a specific string column if its not allowed', function () {
    $query = createQueryFromFieldRequest('random-column')->toSql();

    $expected = TestModel::query()->toSql();

    expect($query)->toEqual($expected);
});

it('can fetch sketchy array columns if they are allowed fields', function () {
    $query = createQueryFromFieldRequest(['test_models' => 'name->first,id'])
        ->allowedFields('name->first', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name->first", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
});

it('can fetch sketchy string columns if they are allowed fields', function () {
    $query = createQueryFromFieldRequest('name->first,id')
        ->allowedFields('name->first', 'id')
        ->toSql();

    $expected = TestModel::query()
        ->select("{$this->modelTableName}.name->first", "{$this->modelTableName}.id")
        ->toSql();

    expect($query)->toEqual($expected);
});

it('guards against not allowed array fields', function () {
    $this->expectException(InvalidFieldQuery::class);

    createQueryFromFieldRequest(['test_models' => 'random-column'])
        ->allowedFields('name');
});

it('guards against not allowed string fields', function () {
    $this->expectException(InvalidFieldQuery::class);

    createQueryFromFieldRequest('random-column')
        ->allowedFields('name');
});

it('guards against not allowed array fields from an included resource', function () {
    $this->expectException(InvalidFieldQuery::class);

    createQueryFromFieldRequest(['related_models' => 'random_column'])
        ->allowedFields('related_models.name');
});

it('guards against not allowed string fields from an included resource', function () {
    $this->expectException(InvalidFieldQuery::class);

    createQueryFromFieldRequest('related_models.random_column')
        ->allowedFields('related_models.name');
});

it('can fetch only requested array columns from an included model', function () {
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => [
            'test_models' => 'id',
            'related_models' => 'name',
        ],
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('related_models.name', 'id')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`name` from `related_models`');
});

it('can fetch only requested string columns from an included model', function () {
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,related_models.name',
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('related_models.name', 'id')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`name` from `related_models`');
});

it('can fetch only requested string columns from an included belongs to many model', function () {
    TestModel::first()->relatedThroughPivotModels()->create([
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,related_through_pivot_models.id,related_through_pivot_models.name',
        'include' => ['relatedThroughPivotModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('id', 'related_through_pivot_models.id', 'related_through_pivot_models.name')
        ->allowedIncludes('relatedThroughPivotModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedThroughPivotModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_through_pivot_models`.`id`, `related_through_pivot_models`.`name`, `pivot_models`.`test_model_id` as `pivot_test_model_id`, `pivot_models`.`related_through_pivot_model_id` as `pivot_related_through_pivot_model_id` from `related_through_pivot_models` inner join `pivot_models` on `related_through_pivot_models`.`id` = `pivot_models`.`related_through_pivot_model_id` where `pivot_models`.`test_model_id` in (');
});

it('can fetch only requested string columns from an included model jsonApi format', function () {
    config(['query-builder.convert_relation_table_name_strategy' => 'camelCase']);
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,relatedModels.name',
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('relatedModels.name', 'id')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`name` from `related_models`');
});

it('can fetch only requested string columns from an included model with relation convert strategy "none"', function () {
    config(['query-builder.convert_relation_names_to_snake_case_plural' => false]);
    config(['query-builder.convert_relation_table_name_strategy' => 'none']);
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,relatedModels.name',
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('relatedModels.name', 'id')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`name` from `related_models`');
});

it('can fetch only requested string columns from an included model jsonApi format with field conversion', function () {
    config(['query-builder.convert_field_names_to_snake_case' => true]);
    config(['query-builder.convert_relation_table_name_strategy' => 'camelCase']);

    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,relatedModels.fullName',
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('relatedModels.fullName', 'id')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`full_name` from `related_models`');
});

it('can fetch only requested string columns from an included model through pivot jsonApi format', function () {
    config(['query-builder.convert_relation_table_name_strategy' => 'camelCase']);

    $this->model->relatedThroughPivotModels()->create([
        'id' => $this->model->id + 1,
        'name' => 'Test',
    ]);

    $request = new Request([
        'fields' => 'id,relatedThroughPivotModels.name',
        'include' => ['relatedThroughPivotModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('relatedThroughPivotModels.name', 'id')
        ->allowedIncludes('relatedThroughPivotModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedThroughPivotModels;

    $this->assertQueryLogContains('select `test_models`.`id` from `test_models`');
    $this->assertQueryLogContains('select `related_through_pivot_models`.`name`, `pivot_models`.`test_model_id` as `pivot_test_model_id`, `pivot_models`.`related_through_pivot_model_id` as `pivot_related_through_pivot_model_id` from `related_through_pivot_models`');
});

it('can fetch requested array columns from included models up to two levels deep', function () {
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => [
            'test_models' => 'id,name',
            'related_models.test_models' => 'id',
        ],
        'include' => ['relatedModels.testModel'],
    ]);

    $result = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('related_models.test_models.id', 'id', 'name')
        ->allowedIncludes('relatedModels.testModel')
        ->first();

    $this->assertArrayHasKey('name', $result);

    expect($result->relatedModels->first()->testModel->toArray())->toEqual(['id' => $this->model->id]);
});

it('can fetch requested array columns from included models up to two levels deep jsonApi mapper', function () {
    config(['query-builder.convert_field_names_to_snake_case' => true]);
    config(['query-builder.convert_relation_table_name_strategy' => 'camelCase']);

    $relatedModel = RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $relatedModel->nestedRelatedModels()->create([
        'name' => 'nested related',
    ]);

    $request = new Request([
        'fields' => 'id,name,relatedModels.id,relatedModels.name,nestedRelatedModels.id,nestedRelatedModels.name',
        'include' => ['nestedRelatedModels', 'relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('id', 'name', 'relatedModels.id', 'relatedModels.name', 'nestedRelatedModels.id', 'nestedRelatedModels.name')
        ->allowedIncludes('relatedModels', 'nestedRelatedModels');

    DB::enableQueryLog();
    $queryBuilder->first();

    $this->assertQueryLogContains('select `test_models`.`id`, `test_models`.`name` from `test_models`');
    $this->assertQueryLogContains('select `nested_related_models`.`id`, `nested_related_models`.`name`, `related_models`.`test_model_id` as `laravel_through_key` from `nested_related_models`');
});

it('can fetch requested string columns from included models up to two levels deep', function () {
    RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);

    $request = new Request([
        'fields' => 'id,name,related_models.test_models.id',
        'include' => ['relatedModels.testModel'],
    ]);

    $result = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('related_models.test_models.id', 'id', 'name')
        ->allowedIncludes('relatedModels.testModel')
        ->first();

    $this->assertArrayHasKey('name', $result);

    expect($result->relatedModels->first()->testModel->toArray())->toEqual(['id' => $this->model->id]);
});

it('throws an exception when calling allowed includes before allowed fields but with requested fields', function () {
    $request = new Request([
        'fields' => [
            'test_models' => 'id',
            'related_models' => 'name',
        ],
        'include' => ['relatedModels'],
    ]);

    $this->expectException(UnknownIncludedFieldsQuery::class);

    QueryBuilder::for(TestModel::class, $request)
        ->allowedIncludes('relatedModels')
        ->allowedFields('name');
});

it('throws an exception when requesting fields for an allowed included without any allowed fields', function () {
    $request = new Request([
        'fields' => [
            'test_models' => 'id',
            'related_models' => 'name',
        ],
        'include' => ['relatedModels'],
    ]);

    $this->expectException(UnknownIncludedFieldsQuery::class);

    QueryBuilder::for(TestModel::class, $request)
        ->allowedIncludes('relatedModels');
});

it('can allow specific fields on an included model', function () {
    $request = new Request([
        'fields' => ['related_models' => 'id,name'],
        'include' => ['relatedModels'],
    ]);

    $queryBuilder = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('related_models.id', 'related_models.name')
        ->allowedIncludes('relatedModels');

    DB::enableQueryLog();

    $queryBuilder->first()->relatedModels;

    $this->assertQueryLogContains('select * from `test_models`');
    $this->assertQueryLogContains('select `related_models`.`id`, `related_models`.`name` from `related_models`');
});

it('wont use sketchy field requests', function () {
    $request = new Request([
        'fields' => ['test_models' => 'id->"\')from test_models--injection'],
    ]);

    DB::enableQueryLog();

    QueryBuilder::for(TestModel::class, $request)->get();

    $this->assertQueryLogDoesntContain('--injection');
});

it('selects requested fields from nested includes using the configured naming strategy', function (?string $strategy, string $fieldTable, bool $convertRelationNames = true, bool $aliased = false) {
    config(['query-builder.convert_relation_table_name_strategy' => $strategy]);
    config(['query-builder.convert_relation_names_to_snake_case_plural' => $convertRelationNames]);

    $parentFieldTable = $convertRelationNames ? 'related_models' : 'relatedModels';
    $include = $aliased ? 'nested-alias' : 'relatedModels.nestedRelatedModels';

    $related = RelatedModel::create([
        'test_model_id' => $this->model->id,
        'name' => 'related',
    ]);
    $nested = $related->nestedRelatedModels()->create(['name' => 'nested related']);

    $request = new Request([
        'fields' => [
            '_' => 'id,name',
            $parentFieldTable => 'id,test_model_id',
            $fieldTable => 'id,related_model_id',
        ],
        'include' => [$include],
    ]);

    $result = QueryBuilder::for(TestModel::class, $request)
        ->allowedFields('id', 'name', "{$parentFieldTable}.id", "{$parentFieldTable}.test_model_id", "{$fieldTable}.id", "{$fieldTable}.related_model_id")
        ->allowedIncludes($aliased ? AllowedInclude::relationship($include, 'relatedModels.nestedRelatedModels') : $include)
        ->first();

    expect($result->getAttributes())->toBe([
        'id' => $this->model->id,
        'name' => $this->model->name,
    ])->and($result->relatedModels->first()->getAttributes())->toBe([
        'id' => $related->id,
        'test_model_id' => $this->model->id,
    ])->and($result->relatedModels->first()->nestedRelatedModels->first()->getAttributes())->toBe([
        'id' => $nested->id,
        'related_model_id' => $related->id,
    ]);
})->with([
    'snake case table' => ['snake_case', 'nested_related_models'],
    'camel case table' => ['camelCase', 'nestedRelatedModels'],
    'unchanged table name' => ['none', 'nested_related_models'],
    'default relation path' => [null, 'related_models.nested_related_models'],
    'relation path with table resolution enabled' => ['camelCase', 'related_models.nested_related_models'],
    'unconverted relation path' => [null, 'relatedModels.nestedRelatedModels', false],
    'unconverted relation path with table resolution enabled' => ['snake_case', 'relatedModels.nestedRelatedModels', false],
    'aliased snake case table' => ['snake_case', 'nested_related_models', true, true],
    'aliased camel case table' => ['camelCase', 'nestedRelatedModels', true, true],
    'aliased unchanged table name' => ['none', 'nested_related_models', true, true],
]);

// Helpers
function createQueryFromFieldRequest(array|string $fields = []): QueryBuilder
{
    $request = new Request([
        'fields' => $fields,
    ]);

    return QueryBuilder::for(TestModel::class, $request);
}
