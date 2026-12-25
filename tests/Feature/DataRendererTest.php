<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Zerotoprod\DataModel\DataModel;
use ZeroToProd\DbModel\ColumnDefinition;
use ZeroToProd\DbModel\ColumnType;
use ZeroToProd\DbModel\DataRenderer;
use ZeroToProd\DbModel\DataSettings;
use ZeroToProd\DbModel\Internal\Installer;
use ZeroToProd\DbModel\SourceSchema;
use ZeroToProd\DbModel\TableDefinition;
use ZeroToProd\DbModel\Tests\Fixtures\Db\Testing\Widgets;
use ZeroToProd\DbModel\Tests\Fixtures\Origin;
use ZeroToProd\DbModel\Tests\Fixtures\Other\Secret as OtherSecret;
use ZeroToProd\DbModel\Tests\Fixtures\Secret;

afterEach(function (): void {
    File::deleteDirectory(dataPath());
    File::delete(Installer::path());
});

function dataPath(): string
{
    return storage_path('framework/testing/db-model-data');
}

/** @param  array<string, mixed>  $data */
function dataRenderer(array $data = []): DataRenderer
{
    config(['db-model.data' => $data]);
    $SourceSchema = SourceSchema::make('Testing');
    assert($SourceSchema->DataSettings instanceof DataSettings);

    return new DataRenderer($SourceSchema, $SourceSchema->DataSettings);
}

/** @param  list<ColumnDefinition>  $columns */
function dataTable(string $name, array $columns = []): TableDefinition
{
    return new TableDefinition($name, '', array_column($columns, null, 'name'));
}

test('a data class names its columns by the enum and declares no constants', function (): void {
    $rendered = dataRenderer(['attribute' => Origin::class, 'types' => ['sprockets.token' => Secret::class]])->render(dataTable('sprockets', [
        new ColumnDefinition('id', 'uuid', comment: "Closes */ the\n comment"),
        new ColumnDefinition('token', 'text', nullable: true),
        new ColumnDefinition('meta', 'jsonb', comment: 'What else is known', nullable: true),
        new ColumnDefinition('seen_at', 'timestamptz'),
    ]));

    expect($rendered)->toBe(<<<'PHP'
        <?php

        declare(strict_types=1);

        namespace ZeroToProd\DbModel\Tests\Fixtures\Db\Testing;

        use DateTimeInterface;
        use Illuminate\Support\Carbon;
        use ZeroToProd\DbModel\Tests\Fixtures\Origin;
        use ZeroToProd\DbModel\Tests\Fixtures\Secret;
        use Zerotoprod\DataModel\DataModel;
        use Zerotoprod\DataModel\Describe;

        /** A row of the `sprockets` table. */
        readonly class SprocketData
        {
            use DataModel;

            /** Closes * / the comment */
            #[Origin(Sprockets::id)]
            public string $id;

            #[Origin(Sprockets::token)]
            #[Describe(['nullable'])]
            public ?Secret $token;

            /**
             * What else is known
             *
             * @var array<array-key, mixed>|null
             */
            #[Origin(Sprockets::meta)]
            #[Describe(['cast' => static function (array|string|null $value): ?array {
                return is_string($value) ? (array) json_decode($value, true, 512, JSON_THROW_ON_ERROR) : $value;
            }])]
            public ?array $meta;

            #[Origin(Sprockets::seen_at)]
            #[Describe(['cast' => static function (DateTimeInterface|string $value): Carbon {
                return Carbon::parse($value);
            }])]
            public Carbon $seen_at;
        }

        PHP);
});

test('each column type has a php type', function (ColumnType $ColumnType, string $type): void {
    expect(dataRenderer()->render(dataTable('sprockets', [new ColumnDefinition('value', $ColumnType->value)])))
        ->toContain("    public {$type} \$value;")
        ->not->toContain('#[Origin');
})->with([
    [ColumnType::bigint, 'int'],
    [ColumnType::tinyint, 'int'],
    [ColumnType::boolean, 'bool'],
    [ColumnType::double, 'float'],
    [ColumnType::decimal, 'string'],
    [ColumnType::json, 'array'],
    [ColumnType::date, 'Carbon'],
]);

test('db-model:generate writes data classes that read a row', function (): void {
    $this->defineFixtureTables();
    Schema::table('widgets', static function (Blueprint $table): void {
        $table->boolean('ready');
        $table->json('meta')->nullable();
    });

    config(['db-model.data' => [
        'suffix' => 'Row',
        'attribute' => '\\'.Origin::class,
        'except' => ['gadgets'],
        'types' => ['widgets.label' => Secret::class],
    ]]);

    $arguments = ['--schema' => 'Testing', '--path' => dataPath()];

    expect(Artisan::call('db-model:generate', $arguments))->toBe(Command::SUCCESS)
        ->and(Artisan::output())->toContain('enums and data classes were written')
        ->and(File::exists(dataPath().'/Widgets.php'))->toBeTrue()
        ->and(File::exists(dataPath().'/GadgetRow.php'))->toBeFalse()
        // The enum says what it did before: a tinyint, which the check still agrees with.
        ->and(File::get(dataPath().'/Widgets.php'))->not->toContain('boolean')
        ->and(Artisan::call('db-model:generate', $arguments))->toBe(Command::SUCCESS)
        ->and(Artisan::output())->not->toContain('updated');

    require dataPath().'/WidgetRow.php';

    $class = 'ZeroToProd\\DbModel\\Tests\\Fixtures\\Db\\Testing\\WidgetRow';
    $row = [
        'id' => 'a', 'label' => 'hush', 'notes' => null, 'summary' => 's', 'body' => 'b', 'active' => 5, 'count' => 1,
        'total' => 2, 'created_at' => '2026-01-02 03:04:05', 'ready' => true, 'meta' => '{"a":1}',
    ];
    $Widget = $class::from($row);
    $Empty = $class::from([...$row, 'created_at' => null, 'meta' => null]);
    $Reflection = new ReflectionClass($class);

    expect($Widget->label)->toEqual(new Secret('hush'))
        ->and($Widget->notes)->toBeNull()
        ->and($Widget->active)->toBe(5)
        ->and($Widget->ready)->toBeTrue()
        ->and((string) $Reflection->getProperty('ready')->getType())->toBe('bool')
        ->and($Widget->meta)->toBe(['a' => 1])
        ->and($Widget->created_at)->toBeInstanceOf(Carbon::class)
        ->and($Empty->created_at)->toBeNull()
        ->and($Empty->meta)->toBeNull()
        ->and($Reflection->getConstants())->toBeEmpty()
        ->and($Reflection->getProperty('label')->getAttributes(Origin::class)[0]->newInstance()->column)->toBe(Widgets::label);
});

test('data classes can live apart from the enums', function (): void {
    $data = ['namespace' => '\\App\\Rows\\{schema}\\', 'path' => dataPath().'/{schema}/Rows/', 'except' => ['gadgets']];
    $TableDefinition = dataTable('sprockets', [new ColumnDefinition('id', 'uuid')]);
    $enum = 'use ZeroToProd\\DbModel\\Tests\\Fixtures\\Db\\Testing\\Sprockets;';

    expect(dataRenderer([...$data, 'attribute' => Origin::class])->render($TableDefinition))
        ->toContain('namespace App\\Rows\\Testing;')
        ->toContain($enum)
        ->toContain('#[Origin(Sprockets::id)]')
        // Without the attribute nothing names the enum.
        ->and(dataRenderer($data)->render($TableDefinition))->not->toContain($enum);

    $this->defineFixtureTables();

    // The enums are committed, and match the tables, so nothing is written over them.
    expect(Artisan::call('db-model:generate', ['--schema' => 'Testing']))->toBe(Command::SUCCESS)
        ->and(Artisan::output())->toContain('WidgetData')
        ->and(array_map(basename(...), File::files(dataPath().'/Testing/Rows')))->toBe(['WidgetData.php'])
        ->and(File::exists(dirname(__DIR__).'/Fixtures/Db/Testing/WidgetData.php'))->toBeFalse();
});

test('an asked for path takes the data classes too', function (): void {
    $this->defineFixtureTables();
    config(['db-model.data' => ['namespace' => 'App\\Rows', 'path' => dataPath().'/configured']]);

    expect(Artisan::call('db-model:generate', ['--schema' => 'Testing', '--path' => dataPath().'/asked']))->toBe(Command::SUCCESS)
        ->and(File::exists(dataPath().'/asked/WidgetData.php'))->toBeTrue()
        ->and(File::exists(dataPath().'/configured'))->toBeFalse();
});

test('db-model:generate writes nothing when a data class cannot be named', function (): void {
    $this->defineFixtureTables();
    Schema::create('widget_data', static fn (Blueprint $table) => $table->id());
    config(['db-model.data' => []]);

    expect(static fn (): int => Artisan::call('db-model:generate', ['--schema' => 'Testing', '--path' => dataPath()]))
        ->toThrow(RuntimeException::class, 'would be named [WidgetData], as the enum of [widget_data] is')
        ->and(File::exists(dataPath()))->toBeFalse();
});

test('two tables cannot share a data class', function (): void {
    $tables = ['sprocket' => dataTable('sprocket'), 'sprockets' => dataTable('sprockets')];

    expect(static fn (): array => dataRenderer()->files($tables))
        ->toThrow(RuntimeException::class, 'as the data class of [sprocket] is')
        ->and(array_keys(dataRenderer(['except' => ['sprocket']])->files($tables)))->toBe(['SprocketData']);
});

test('two classes of one name cannot be imported', function (): void {
    $DataRenderer = dataRenderer(['types' => ['sprockets.a' => Secret::class, 'sprockets.b' => OtherSecret::class]]);

    expect(static fn (): string => $DataRenderer->render(dataTable('sprockets', [
        new ColumnDefinition('a', 'text'), new ColumnDefinition('b', 'text'),
    ])))->toThrow(RuntimeException::class, 'would use two classes of one name');
});

test('a configured type has to name a column of its table', function (): void {
    $DataRenderer = dataRenderer(['types' => ['sprockets.tokn' => Secret::class, 'elsewhere.token' => Secret::class]]);

    expect(static fn (): string => $DataRenderer->render(dataTable('sprockets', [new ColumnDefinition('token', 'text')])))
        ->toThrow(RuntimeException::class, 'names a column that does not exist: [sprockets.tokn]')
        ->and($DataRenderer->render(dataTable('gears')))->toContain('readonly class GearData');
});

test('the settings are checked', function (mixed $data, string $message): void {
    expect(static fn (): ?DataSettings => DataSettings::make($data))->toThrow(RuntimeException::class, $message);
})->with([
    'not an array' => [true, '[db-model.data] is neither null nor an array'],
    'an unknown setting' => [['type' => []], 'has no setting named [type]'],
    'an empty suffix' => [['suffix' => ''], '[db-model.data.suffix]'],
    'a namespace without a path' => [['namespace' => 'App\\Rows'], 'are set together, or not at all'],
    'a path without a namespace' => [['path' => '/rows'], 'are set together, or not at all'],
    'an empty namespace' => [['namespace' => '\\', 'path' => '/rows'], 'are set together, or not at all'],
    'a trait that is not one' => [['trait' => Secret::class], '[db-model.data.trait] is not a trait'],
    'an attribute that is not a class' => [['attribute' => 'Missing'], '[db-model.data.attribute] is not a class'],
    'tables that are not names' => [['except' => [1]], '[db-model.data.except]'],
    'types that are not an array' => [['types' => 'x'], '[db-model.data.types] is not an array'],
    'a type that is not a class' => [['types' => ['a.b' => 1]], 'names no class for [a.b]: [int]'],
]);

test('the installer keeps the data settings', function (?array $data): void {
    config(['db-model.data' => $data]);

    File::put(Installer::path(), Installer::configuration('App\\Db', 'app/Db', DataModel::class, [], true, 'db-model'));

    expect((require Installer::path())['data'])->toBe($data);
})->with([
    'none' => [null],
    'all' => [[
        'suffix' => 'Row', 'namespace' => 'App\\Rows\\{schema}', 'path' => '/rows/{schema}', 'trait' => DataModel::class, 'attribute' => null, 'except' => ['migrations', 'jobs'], 'types' => ['users.email' => Secret::class],
    ]],
    'defaults' => [[]],
]);

test('the installer writes the data path for any machine', function (): void {
    $data = ['namespace' => 'App\\Rows', 'path' => app_path('Rows')];
    config(['db-model.data' => $data]);

    File::put(Installer::path(), Installer::configuration('App\\Db', 'app/Db', DataModel::class, [], true, 'db-model'));

    expect((require Installer::path())['data'])->toBe($data)
        ->and(File::get(Installer::path()))->toContain("'path' => app_path('Rows'),");
});
