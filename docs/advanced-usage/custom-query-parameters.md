---
title: Custom query parameters
weight: 10
---

By default, the query builder retrieves query parameters from
the current HTTP request.

You can customize how query parameters are resolved by passing
an implementation of the `QueryParameters` contract as the
second argument to `QueryBuilder::for()`.

This is useful when working with alternative query parameter
formats, arrays, data transfer objects, or when building queries
outside an HTTP request lifecycle.

## Extending the default request

If you only need to customize how specific query parameters
are resolved, you can extend the `QueryBuilderRequest` class.

For example, consider an API that uses the following query string:

`GET /users?keyword=john&status=active`

You can map these parameters to the corresponding filters by
overriding the `filters` method.

```php
use Illuminate\Support\Collection;
use Spatie\QueryBuilder\QueryBuilderRequest;

class CustomQueryBuilderRequest extends QueryBuilderRequest
{
    public function filters(): Collection
    {
        return collect([
            'name' => $this->input('keyword'),
            'status' => $this->input('status'),
        ])->reject(fn ($value) => $value === null);
    }
}
```

You can then pass an instance of your custom request to the
query builder.

```php
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

$users = QueryBuilder::for(
    User::class,
    CustomQueryBuilderRequest::fromRequest(request()),
)
    ->allowedFilters([
        AllowedFilter::partial('name'),
        AllowedFilter::exact('status'),
    ])
    ->get();
```

All other query parameters will continue to be resolved by
the default implementation.

## Implementing the QueryParameters contract

You can implement the `QueryParameters` contract to provide
query parameters from any data source.

The contract defines the following methods:

```php
namespace Spatie\QueryBuilder;

use Illuminate\Support\Collection;

interface QueryParameters
{
    public function filters(): Collection;

    public function sorts(): Collection;

    public function includes(): Collection;

    public function fields(): Collection;
}
```

For example, you can create an implementation that accepts
an array of query parameters.

```php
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
```

You can now build a query without creating an HTTP request.

```php
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

$parameters = new ArrayQueryParameters([
    'filter' => [
        'name' => 'John',
        'status' => 'active',
    ],
    'sort' => ['-created_at'],
    'include' => ['posts'],
    'fields' => [
        'users' => ['id', 'name'],
    ],
]);

$users = QueryBuilder::for(User::class, $parameters)
    ->allowedFields(['id', 'name'])
    ->allowedFilters([
        AllowedFilter::partial('name'),
        AllowedFilter::exact('status'),
    ])
    ->allowedSorts('created_at')
    ->allowedIncludes('posts')
    ->get();
```

## Expected return values

Each method should return a collection containing the resolved
query parameters.

### Filters

A collection of filter names and their corresponding values.

```php
collect([
    'name' => 'John',
    'active' => false,
    'id' => [1, 2, 3],
]);
```

### Sorts

A collection of sort names. Prefix a sort name with a minus
sign to sort in descending order.

```php
collect([
    '-created_at',
    'name',
]);
```

### Includes

A collection of include names.

```php
collect([
    'posts',
    'posts.comments',
]);
```

### Fields

A collection of field names grouped by table name.

```php
collect([
    'users' => ['id', 'name'],
    'posts' => ['id', 'title', 'user_id'],
]);
```

If no parameters are provided for a particular method,
return an empty collection.

```php
return collect();
```

Custom implementations are responsible for normalizing their
input before returning these collections.

The default HTTP request parsing behavior, such as converting
boolean strings or splitting delimited sort and include values,
is not automatically applied to custom implementations.

The query builder will continue to enforce allowed filters,
sorts, includes, and fields as usual.
