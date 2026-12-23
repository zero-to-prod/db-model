<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ZeroToProd\DbModel\ColumnDefinition;
use ZeroToProd\DbModel\ColumnType;
use ZeroToProd\DbModel\DatabaseSchema;
use ZeroToProd\DbModel\Internal\Installer;
use ZeroToProd\DbModel\PhpType;

function postgresDirectory(): string
{
    return dirname(__DIR__).'/Fixtures/Db/PublicSchema';
}

beforeEach(function (): void {
    $this->withConfig(['database.default' => 'pgsql']);
    File::deleteDirectory(postgresDirectory());
    Schema::dropAllTables();

    Schema::create('gizmos', static function (Blueprint $table): void {
        $table->comment('The gizmos');
        $table->id();
        $table->uuid('public_id')->unique();
        $table->char('code', 4);
        $table->string('label', 32)->comment("The gizmo's label");
        $table->smallInteger('rank');
        $table->integer('count');
        $table->boolean('active');
        $table->float('ratio', 24);
        $table->double('weight');
        $table->decimal('price', 8, 2);
        $table->jsonb('meta')->nullable();
        $table->date('released_on');
        $table->time('opens_at');
        $table->timeTz('closes_at');
        $table->timestamp('created_at')->nullable();
        $table->timestampTz('seen_at')->nullable();
        $table->index(['code', 'rank'], 'gizmos_code_rank_index');
    });
});

afterEach(function (): void {
    File::deleteDirectory(postgresDirectory());
});

test('a postgres schema is read with each type under its own name', function (): void {
    $Gizmos = DatabaseSchema::read()['gizmos'];

    expect(array_map(static fn (ColumnDefinition $ColumnDefinition): string => $ColumnDefinition->type, array_values($Gizmos->columns)))->toBe([
        'bigint', 'uuid', 'char', 'varchar', 'smallint', 'int', 'boolean', 'float', 'double', 'decimal', 'jsonb',
        'date', 'time', 'timetz', 'timestamp', 'timestamptz',
    ])
        ->and($Gizmos->collate)->toBeEmpty()
        ->and($Gizmos->comment)->toBe('The gizmos')
        ->and($Gizmos->indexes)->toBe(['gizmos_code_rank_index' => ['code', 'rank']])
        ->and($Gizmos->columns['id']->primary_key)->toBeTrue()
        ->and($Gizmos->columns['id']->auto_increment)->toBeTrue()
        ->and($Gizmos->columns['public_id']->unique)->toBeTrue()
        ->and($Gizmos->columns['code']->length)->toBe(4)
        ->and($Gizmos->columns['label']->length)->toBe(32)
        ->and(DatabaseSchema::read('public', 'pgsql'))->toEqual(DatabaseSchema::read());
});

test('the types postgres adds declare a php type and a rule', function (): void {
    expect([ColumnType::boolean->php(), ColumnType::boolean->rule()])->toBe([PhpType::bool, 'boolean'])
        ->and([ColumnType::double->php(), ColumnType::double->rule()])->toBe([PhpType::float, 'numeric'])
        ->and([ColumnType::decimal->php(), ColumnType::decimal->rule()])->toBe([PhpType::string, 'numeric'])
        ->and([ColumnType::uuid->php(), ColumnType::uuid->rule()])->toBe([PhpType::string, 'uuid']);
});

test('the schemas of a postgres connection are listed without the servers own', function (): void {
    expect(array_keys(Installer::databases('pgsql')))->toBe(['public']);
});

test('the public schema installs, generates and checks', function (): void {
    [$enum] = Installer::schema('ZeroToProd\\DbModel\\Tests\\Fixtures\\Db', 'public', 'en_US.utf8');

    expect($enum)->toBe('PublicSchema')
        ->and(Artisan::call('db-model:generate', ['--schema' => $enum, '--database' => 'public']))->toBe(0)
        ->and(File::get(postgresDirectory().'/Gizmos.php'))->not->toContain('Table::collate')
        ->and(Artisan::call('db-model:check', ['--schema' => $enum, '--database' => 'public']))->toBe(0)
        ->and(Artisan::output())->toContain('0 difference(s) found');
});
