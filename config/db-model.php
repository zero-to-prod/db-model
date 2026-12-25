<?php

declare(strict_types=1);

use ZeroToProd\DbModel\HasColumnAttribute;

return [

    /*
    |--------------------------------------------------------------------------
    | Source Artifacts
    |--------------------------------------------------------------------------
    |
    | Where the PHP table enums live. `namespace` and `path` must describe the
    | same place: a directory holding one subdirectory per schema, named after
    | it. `--schema=App` therefore resolves to:
    |
    |     App\Sources\Db\App\App   the enum carrying the #[Schema] attribute
    |     app/Sources/Db/App/*.php the enums carrying the #[Table] attribute
    |
    */

    'namespace' => 'App\\Sources\\Db',

    'path' => app_path('Sources/Db'),

    /*
    |--------------------------------------------------------------------------
    | Column Trait
    |--------------------------------------------------------------------------
    |
    | The trait every generated table enum uses. The default reads the
    | #[Column] attribute and derives the validation rules from it.
    |
    | Anything else a column implies — an OpenApi schema, an Eloquent cast — is
    | yours to define. Point this at a trait of your own that uses
    | HasColumnAttribute, and the generator will use it instead.
    |
    */

    'trait' => HasColumnAttribute::class,

    /*
    |--------------------------------------------------------------------------
    | Enum Interfaces
    |--------------------------------------------------------------------------
    |
    | The interface every generated table enum implements. Null declares none,
    | which is the default. A single class-string, or a list of them:
    |
    |     'implements' => App\Sources\Db\Authority::class,
    |     'implements' => [App\Sources\Db\Authority::class, Stringable::class],
    |
    | The generator writes the `implements` clause and the imports it needs.
    | Satisfying the interface is yours to do, on the trait above.
    |
    */

    'implements' => null,

    /*
    |--------------------------------------------------------------------------
    | Data Classes
    |--------------------------------------------------------------------------
    |
    | Null generates none, which is the default. An array has the generator
    | write a class for each table enum that holds one row of the table. It needs
    | zero-to-prod/data-model. Every setting may be left out:
    |
    |     'data' => [
    |         'suffix' => 'Data',      `users` becomes UserData
    |         'namespace' => 'App\\Data\\{schema}',
    |         'path' => app_path('Data/{schema}'),
    |         'trait' => App\Traits\DataModel::class,
    |         'attribute' => App\Attributes\Source::class,
    |         'except' => ['migrations'],
    |         'types' => ['users.email' => App\Values\Email::class],
    |     ],
    |
    | `namespace` and `path` are set together, and must describe the same place.
    | `{schema}` in them is the name of the schema. Without them the classes are
    | written beside the enums.
    |
    | `trait` defaults to the one data-model has. `attribute` is an attribute
    | of your own, given the enum case of the column a property holds. `types`
    | names the class a column is read as.
    |
    */

    'data' => null,

    /*
    |--------------------------------------------------------------------------
    | MCP Server
    |--------------------------------------------------------------------------
    |
    | The package registers an MCP server so coding agents can read how it is
    | meant to be used. It requires laravel/mcp, and is a no-op without it:
    |
    |     composer require --dev laravel/mcp
    |     php artisan mcp:start db-model
    |
    | The `handle` is the name the server is registered under, which is the
    | argument to `mcp:start` and the name your agent refers to it by.
    |
    */

    'mcp' => [
        'enabled' => true,
        'handle' => 'db-model',
    ],

];
