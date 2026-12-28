<?php

declare(strict_types=1);

use ZeroToProd\DbModel\ColumnDefinition;
use ZeroToProd\DbModel\ColumnType;
use ZeroToProd\DbModel\SourceSchema;
use ZeroToProd\DbModel\TableDefinition;
use ZeroToProd\DbModel\TableRenderer;

test('a name PHP reserves from class constants and classes takes an underscore', function (): void {
    expect(SourceSchema::member('class'))->toBe('class_')
        ->and(SourceSchema::member('Class'))->toBe('Class_')
        ->and(SourceSchema::member('CLASS'))->toBe('CLASS_')
        ->and(SourceSchema::member('classes'))->toBe('classes')
        ->and(SourceSchema::member('404_redirect'))->toBe('FourZeroFour_redirect');
});

test('a table named class has a class name PHP accepts', function (): void {
    expect(SourceSchema::make('Testing')->className('class'))->toBe('Class_');
});

test('a column named class is written as a case that is not class', function (): void {
    $rendered = new TableRenderer(SourceSchema::make('Testing'))->render(new TableDefinition(
        'classifications',
        'utf8mb4_unicode_ci',
        [
            'class' => new ColumnDefinition(name: 'class', type: ColumnType::varchar->value, length: 30),
        ],
    ));

    expect($rendered)->toContain("        Column::name => self::class_,\n")
        ->and($rendered)->toContain("    case class_ = 'class';")
        ->and($rendered)->not->toContain('case class =')
        ->and($rendered)->not->toContain('self::class,');
});

test('an enum with a column and an index named class is valid PHP', function (): void {
    $rendered = new TableRenderer(SourceSchema::make('Testing'))->render(new TableDefinition(
        'classifications',
        'utf8mb4_unicode_ci',
        [
            'id' => new ColumnDefinition(name: 'id', type: ColumnType::int->value, primary_key: true),
            'class' => new ColumnDefinition(name: 'class', type: ColumnType::varchar->value, length: 30),
        ],
        indexes: ['class' => ['class']],
    ));

    $file = tempnam(sys_get_temp_dir(), 'reserved').'.php';
    file_put_contents($file, $rendered);

    exec('php -l '.escapeshellarg($file).' 2>&1', $output, $status);
    unlink($file);

    expect($status)->toBe(0, implode("\n", $output));
});
