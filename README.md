# Db Model

Generates PHP artifacts to represent database schemas.

This is useful if you want a single source of truth for your database schema that you can reference in your codebase.

Install the package with `db-model:install`. 

Scaffold PHP representation of your database tables with `db-model:generate`. 
Check them with `db-model:check`.

## Requirements

- PHP `^8.5`
- [Laravel](https://laravel.com/) 13
- MySQL 8 or PostgreSQL

## Installation

```bash
composer require zero-to-prod/db-model
```

### Configuration

CLI install:

```bash
php artisan db-model:install
```

Rerunning it is safe.

To publish the configuration file by itself instead:

```bash
php artisan vendor:publish --tag=db-model-config
```

`namespace` and `path` must describe the same place: a directory holding one
subdirectory per schema, named after it.

```php
'namespace' => 'App\\Sources\\Db',
'path' => app_path('Sources/Db'),
```

## Usage

Scaffold a table enum beside it for every table in the database:

```bash
php artisan db-model:generate            # writes to the configured path
php artisan db-model:generate --dry-run  # reports what it would write
```

```php
// app/Sources/Db/App/Users.php
namespace App\Sources\Db\App;

use ZeroToProd\DbModel\Column;
use ZeroToProd\DbModel\ColumnType;
use ZeroToProd\DbModel\HasColumnAttribute;
use ZeroToProd\DbModel\Table;

/**
 * @method string type()
 * @method string|null comment()
 * @method int|null length()
 * @method bool|null nullable()
 * @method bool|null unique()
 * @method bool|null primary_key()
 * @method bool|null auto_increment()
 */
#[Table(
    schema: App::class,
    attributes: [
        Table::name => 'users',
        Table::comment => 'The users table',
        Table::collate => 'utf8mb4_unicode_ci',
    ]
)]
enum Users: string
{
    use HasColumnAttribute;

    #[Column([
        Column::name => self::email,
        Column::comment => 'The users email',
        Column::type => ColumnType::varchar->value,
        Column::length => 255,
        Column::nullable => false,
        Column::unique => true,
    ])]
    case email = 'email';
}
```

```php
Users::email->value;      // 'email'
Users::email->rules();    // ['required', 'string', 'max:255']
Users::email->type();     // 'varchar'
Users::email->length();   // 255
Users::email->unique();   // true
Users::email->comment();  // 'The users email'
```

`rules()` states only what the schema itself constrains. Uniqueness,
confirmation and any format the database does not enforce belong to the
request:

```php
public function rules(): array
{
    return [
        'email' => [...Users::email->rules(), 'email', 'unique:users'],
        'password' => [...Users::password->rules(), 'confirmed'],
    ];
}
```

```php
// config/db-model.php
'trait' => App\Sources\Db\HasColumn::class,
```

```bash
php artisan db-model:generate   # the enums now `use HasColumn`
```

```php
Users::created_at->cast();   // 'immutable_datetime'
Users::created_at->rules();  // ['nullable', 'date'] — still from the package
```

### Interfaces

`implements` names an interface every generated table enum declares — a single
class-string, or a list of them. It defaults to `null`, which declares none:

```php
// config/db-model.php
'implements' => App\Sources\Db\Authority::class,
'implements' => [App\Sources\Db\Authority::class, App\Sources\Db\Sortable::class],
```

```bash
php artisan db-model:generate
```

```php
enum Users: string implements Authority, Sortable
{
    use HasColumn;
```

The generator writes the clause and the imports it needs. Satisfying the
interface is yours to do, on the `trait` above.

### Data classes

`data` has the generator write a class for each table enum that holds one row
of the table. It defaults to `null`, which writes none. The classes use
[`zero-to-prod/data-model`](https://github.com/zero-to-prod/data-model):

```bash
composer require zero-to-prod/data-model
```

```php
// config/db-model.php
'data' => [
    'suffix' => 'Data',
    'attribute' => App\Attributes\Source::class,
    'except' => ['migrations'],
    'types' => ['users.email' => App\Values\Email::class],
],
```

```php
/** A row of the `users` table. */
readonly class UserData
{
    use DataModel;

    /** The users email */
    #[Source(Users::email)]
    public Email $email;
}
```

```php
$UserData = UserData::from([Users::email->value => $email]);
```

Every setting may be left out:

- `suffix` ends the class name, after the singular of the table. Defaults to
  `Data`.
- `namespace` and `path` say where the classes go. They are set together and
  must describe the same place, and `{schema}` in them is the name of the
  schema. By default the classes are written beside the enums.
- `trait` is the trait each class uses. Defaults to
  `Zerotoprod\DataModel\DataModel`. One of your own should use that one.
- `attribute` is an attribute of your own, whose constructor takes a
  `BackedEnum`: the case of the column the property holds. Defaults to `null`,
  which writes none.
- `except` lists the tables that get no class.
- `types` names the class a column is read as, by `table.column`. If it has a
  static `from()`, that is called with the value.

To keep the enums apart from the classes that read them:

```php
'namespace' => 'App\\Sources',
'path' => app_path('Sources'),
'data' => [
    'namespace' => 'App\\Data\\{schema}',
    'path' => app_path('Data/{schema}'),
],
```

Dates are read as `Illuminate\Support\Carbon`, JSON as an array, and MySQL's
`tinyint(1)` as a bool. The files are rewritten on every run, so do not edit
them. `db-model:check` compares the enums alone, and the class of a dropped
table is yours to delete, as its enum is.

### Checking for drift

Add the check to your pipeline. It names every difference and exits non-zero:

```bash
php artisan db-model:check
```

Both commands take `--schema` to select the schema, defaulting to `App`, plus
`--connection` and `--database` to say where to read it from. Without them the
default connection and its own database are read:

```bash
php artisan db-model:check --schema=Reporting --connection=mysql --database=reporting
php artisan db-model:generate --schema=Reporting --database=reporting --path=/tmp/reporting
```

`--path` takes the enums and the data classes alike, wherever they are configured
to go.

To generate only some tables, repeat `--table`. Only the named tables are written,
and a name that the database does not have fails the run before anything is written:

```bash
php artisan db-model:generate --schema=Reporting --connection=mysql --table=store_items --dry-run
```

### PostgreSQL

A PostgreSQL schema takes the place of a MySQL database: `--database=public`
reads the `public` schema, and `db-model:install` offers the schemas of the
connection's database. A name PHP reserves gets a `Schema` suffix, so `public`
becomes the `PublicSchema` enum, run as `--schema=PublicSchema`.

Columns are declared by the type they have, so `int4` reads as `int`, `int8` as
`bigint` and `bpchar` as `char`, while `uuid`, `jsonb`, `boolean` and
`timestamptz` keep their names. A table carries no collation.

## Agent development

The package registers an [MCP](https://modelcontextprotocol.io/) server so
coding agents can read how it is meant to be used. It requires
[`laravel/mcp`](https://github.com/laravel/mcp), and registers nothing without
it.

```bash
composer require --dev laravel/mcp
php artisan mcp:start db-model
```

Register it with your agent:

```bash
claude mcp add db-model -- php artisan mcp:start db-model
```

Three tools are exposed:

- `readme` — this document.
- `api` — the exact signature of every public class, property and method.
  Anything unlisted is internal and may change in any release.
- `install` — what `db-model:install` does, without a prompt to answer. Every
  argument defaults to the current setting, `databases` to the connection's
  own database. An unknown database name is answered with the list of real
  ones, and a `config/db-model.php` that says something else is left alone and
  reported until the call passes `overwrite: true`.

```json
{
  "namespace": "App\\Sources\\Db",
  "path": "app/Sources/Db",
  "implements": ["App\\Sources\\Db\\Authority"],
  "databases": ["app", "reporting"],
  "generate": true
}
```

Point the handle somewhere else, or turn the server off, in
`config/db-model.php`:

```php
'mcp' => [
    'enabled' => true,
    'handle' => 'db-model',
],
```

## Development

```bash
composer check   # lint, rector, phpstan, 100% coverage, bc-check — mutates nothing
composer fix     # rector then pint
composer mcp list                      # the server's tools
composer mcp call api '{}'             # call one
```

`composer check` requires a coverage driver (Xdebug or pcov); without one Pest
cannot satisfy the `--min=100` gate.

The tests read real MySQL and PostgreSQL schemas, served by the throwaway
databases in `docker-compose.yaml`. They drop every table in them.

```bash
docker compose run --rm backend composer update
docker compose run --rm backend composer check
```

## License

MIT. See [LICENSE](LICENSE).
