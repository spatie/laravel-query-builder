---
title: JSON:API resources
weight: 3
---

Laravel's [JSON:API resources](https://laravel.com/docs/13.x/eloquent-resources#jsonapi-resources) turn your models into responses that follow the [JSON:API specification](https://jsonapi.org). You can combine them with this package: the query builder handles the `filter`, `sort` and `include` query parameters, and the resource handles the response.

## Basic usage

Both the query builder and the resource read the `fields` query parameter. The query builder uses it to select database columns, while the resource uses it to pick the attributes in the response. We recommend leaving `fields` to the resource by removing it from the request you pass to the query builder:

```php
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\QueryBuilder;

// GET /posts?filter[title]=laravel&sort=-title&include=author&fields[posts]=title&fields[users]=name

public function index(Request $request)
{
    $posts = QueryBuilder::for(Post::class, $request->duplicate($request->except('fields')))
        ->allowedFilters('title')
        ->allowedSorts('title')
        ->allowedIncludes('author')
        ->get();

    return PostResource::collection($posts);
}
```

The resource defines which attributes and relationships can be part of the response:

```php
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class PostResource extends JsonApiResource
{
    public function toAttributes(Request $request): array
    {
        return [
            'title' => $this->title,
            'excerpt' => fn () => str($this->body)->limit(100),
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [
            'author' => UserResource::class,
        ];
    }
}
```

Clients can request any attribute of the resource, including computed ones like `excerpt`. The query will always select all columns.

## Avoid using `allowedFields`

When `allowedFields()` handles the `fields` parameter, only the requested columns are selected. This causes problems with JSON:API resources:

- If the primary key isn't requested, resources will have an empty `id`. If a foreign key isn't requested, included relationships may be empty.
- Requesting a computed attribute throws an `InvalidFieldQuery` exception, because it isn't an allowed field. Allowing it results in an SQL error, because it isn't a column.

Leaving out `allowedFields()` without removing `fields` from the request isn't enough. Requesting fields for an included relationship can still throw an `UnknownIncludedFieldsQuery` exception.

## Ignoring `fields` in your entire app

If all your endpoints return JSON:API resources, you can make the query builder read its fields from a query parameter you don't use. You then don't need to change the request in every controller:

```php
// config/query-builder.php

'parameters' => [
    // ...
    'fields' => 'query_builder_fields',
],
```

This affects every query builder in your app. Endpoints that use `allowedFields()` will no longer respond to the `fields` parameter.

## Always specify the allowed includes

⚠️ The resource also reads the `include` parameter, and loads any requested relationship that it defines, even if the query builder didn't load it. Disallowed includes are only rejected because `allowedIncludes()` throws an `InvalidIncludeQuery` exception.

This means that a relationship defined in the resource can be included by anyone when you don't call `allowedIncludes()`, or when `disable_invalid_include_query_exception` is set to `true`. Call `allowedIncludes()` without arguments to reject all includes.

## Naming includes

The resource looks for the exact relationship name in the `include` parameter. An [include alias](https://spatie.be/docs/laravel-query-builder/v7/features/including-relationships#content-include-aliases) will load the relationship, but it won't be added to the response unless the resource defines a relationship with that name.

Includes for counts and other aggregates only show up in the response when you add them to the attributes of the resource.

The resource always uses the `include` and `fields` parameters with a comma as delimiter. Changing the `include` parameter name or the `delimiter` in the `query-builder` config file does not affect the resource.
