<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Zerotoprod\DataModel\Describe;

/**
 * Writes the class that holds one row of a table, each property named and typed after its column.
 *
 * @internal
 */
final readonly class DataRenderer
{
    private const string describe = Describe::class;

    public function __construct(private SourceSchema $SourceSchema, private DataSettings $DataSettings) {}

    public function className(string $table): string
    {
        return SourceSchema::identifier(Str::studly(Str::singular($table))).$this->DataSettings->suffix;
    }

    /**
     * @param  array<string, TableDefinition>  $tables
     * @return array<string, string> the source of each data class, by class name
     *
     * @throws RuntimeException when two artifacts would be written to one file
     */
    public function files(array $tables): array
    {
        // Compared without case, as class names and some filesystems are.
        $taken = [strtolower(class_basename($this->SourceSchema->schema)) => 'the schema enum'];

        foreach ($tables as $TableDefinition) {
            $taken[strtolower($this->SourceSchema->className($TableDefinition->name))] = "the enum of [{$TableDefinition->name}]";
        }

        $files = [];

        foreach ($tables as $TableDefinition) {
            if (in_array($TableDefinition->name, $this->DataSettings->except, true)) {
                continue;
            }

            $class = $this->className($TableDefinition->name);
            $key = strtolower($class);

            if (isset($taken[$key])) {
                throw new RuntimeException("The data class of [{$TableDefinition->name}] would be named [{$class}], as {$taken[$key]} is. Change [db-model.data.suffix], or list the table in [db-model.data.except].");
            }

            $taken[$key] = "the data class of [{$TableDefinition->name}]";
            $files[$class] = $this->render($TableDefinition);
        }

        return $files;
    }

    public function render(TableDefinition $TableDefinition): string
    {
        $this->assertColumnsExist($TableDefinition);

        $properties = [];
        $imports = [$this->DataSettings->trait];

        if ($this->DataSettings->attribute !== null && $TableDefinition->columns !== []) {
            $imports[] = $this->DataSettings->attribute;
        }

        foreach ($TableDefinition->columns as $ColumnDefinition) {
            $class = $this->DataSettings->types["{$TableDefinition->name}.{$ColumnDefinition->name}"] ?? null;
            $type = $class === null ? $this->type($ColumnDefinition) : class_basename($class);
            $describe = $this->describe($class === null ? $type : null, $ColumnDefinition->nullable);

            if ($class !== null) {
                $imports[] = $class;
            } elseif ($type === 'Carbon') {
                array_push($imports, DateTimeInterface::class, Carbon::class);
            }

            if ($describe !== []) {
                $imports[] = self::describe;
            }

            $properties[] = implode("\n", array_map(static fn (string $line): string => '    '.$line, [
                ...$this->docblock($ColumnDefinition, $type),
                ...$this->attribute($TableDefinition, $ColumnDefinition),
                ...$describe,
                'public '.($ColumnDefinition->nullable ? '?' : '').$type.' $'.SourceSchema::identifier($ColumnDefinition->name).';',
            ]));
        }

        return implode("\n", [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace '.$this->SourceSchema->dataNamespace().';',
            '',
            ...$this->imports($TableDefinition, $imports),
            '',
            "/** A row of the `{$TableDefinition->name}` table. */",
            'readonly class '.$this->className($TableDefinition->name),
            '{',
            implode("\n\n", ['    use '.class_basename($this->DataSettings->trait).';', ...$properties]),
            '}',
            '',
        ]);
    }

    /** A column that was renamed, or misspelt, would otherwise quietly lose the class it is read as. */
    private function assertColumnsExist(TableDefinition $TableDefinition): void
    {
        foreach (array_keys($this->DataSettings->types) as $column) {
            if (Str::beforeLast($column, '.') === $TableDefinition->name && ! isset($TableDefinition->columns[Str::afterLast($column, '.')])) {
                throw new RuntimeException("The configured [db-model.data.types] names a column that does not exist: [{$column}].");
            }
        }
    }

    /**
     * @param  list<string>  $classes
     * @return list<string>
     */
    private function imports(TableDefinition $TableDefinition, array $classes): array
    {
        $namespace = $this->SourceSchema->dataNamespace();
        $enum = $this->SourceSchema->namespace.'\\'.$this->SourceSchema->className($TableDefinition->name);
        $names = [];

        // The class itself needs no import, and like the enum leaves its name to nothing else.
        foreach ([$namespace.'\\'.$this->className($TableDefinition->name), $enum, ...$classes] as $class) {
            $name = strtolower(class_basename($class));

            if (strcasecmp($names[$name] ??= $class, $class) !== 0) {
                throw new RuntimeException("The data class of [{$TableDefinition->name}] would use two classes of one name: [{$names[$name]}] and [{$class}].");
            }
        }

        // Only the attribute names the enum.
        $usesEnum = $this->DataSettings->attribute !== null && $TableDefinition->columns !== [];
        $imports = array_filter($names, static fn (string $class): bool => Str::beforeLast($class, '\\') !== $namespace && ($usesEnum || $class !== $enum));

        sort($imports);

        return array_map(static fn (string $import): string => 'use '.$import.';', $imports);
    }

    private function type(ColumnDefinition $ColumnDefinition): string
    {
        if ($ColumnDefinition->boolean) {
            return 'bool';
        }

        $ColumnType = ColumnType::from($ColumnDefinition->type);

        // Its string is what the database sends. The class holds what the string says.
        if ($ColumnType === ColumnType::json || $ColumnType === ColumnType::jsonb) {
            return 'array';
        }

        return $ColumnType->php() === PhpType::DateTimeInterface ? 'Carbon' : $ColumnType->php();
    }

    /** @return list<string> */
    private function docblock(ColumnDefinition $ColumnDefinition, string $type): array
    {
        $docs = [];

        if ($ColumnDefinition->comment !== null) {
            $docs[] = trim((string) preg_replace('/\s+/', ' ', str_replace('*/', '* /', $ColumnDefinition->comment)));
        }

        if ($type === 'array') {
            $docs[] = '@var array<array-key, mixed>'.($ColumnDefinition->nullable ? '|null' : '');
        }

        return match (count($docs)) {
            0 => [],
            1 => ["/** {$docs[0]} */"],
            default => ['/**', " * {$docs[0]}", ' *', " * {$docs[1]}", ' */'],
        };
    }

    /** @return list<string> */
    private function attribute(TableDefinition $TableDefinition, ColumnDefinition $ColumnDefinition): array
    {
        return $this->DataSettings->attribute === null
            ? []
            : ['#['.class_basename($this->DataSettings->attribute).'('.$this->SourceSchema->className($TableDefinition->name).'::'.SourceSchema::identifier($ColumnDefinition->name).')]'];
    }

    /**
     * How from() reads the column, which it does unaided unless the value may be null or needs a cast.
     *
     * @param  string|null  $type  Null for a configured class, which from() builds or takes as it is
     * @return list<string>
     */
    private function describe(?string $type, bool $nullable): array
    {
        $null = $nullable ? '|null' : '';
        $hint = $nullable ? '?' : '';
        // from() runs a cast even on null, so a nullable cast has to pass it through.
        $guard = $nullable ? '$value === null ? null : ' : '';

        return match (true) {
            $type === 'Carbon' => [
                "#[Describe(['cast' => static function (DateTimeInterface|string{$null} \$value): {$hint}Carbon {",
                "    return {$guard}Carbon::parse(\$value);",
                '}])]',
            ],
            $type === 'array' => [
                "#[Describe(['cast' => static function (array|string{$null} \$value): {$hint}array {",
                '    return is_string($value) ? (array) json_decode($value, true, 512, JSON_THROW_ON_ERROR) : $value;',
                '}])]',
            ],
            $nullable => ["#[Describe(['nullable'])]"],
            default => [],
        };
    }
}
