<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;
use ZeroToProd\DbModel\Internal\Installer;

/** @internal */
final readonly class SourceSchema
{
    /**
     * @param  class-string  $schema
     * @param  trait-string  $trait
     * @param  list<class-string>  $implements  The interfaces every generated table enum declares
     * @param  DataSettings|null  $DataSettings  Null when no data classes are generated
     */
    private function __construct(
        public string $schema,
        public string $namespace,
        public string $directory,
        public string $trait,
        public array $implements,
        public ?DataSettings $DataSettings,
    ) {}

    public static function make(string $name): self
    {
        $namespace = Config::string('db-model.namespace').'\\'.$name;
        $schema = $namespace.'\\'.$name;

        if (! enum_exists($schema) || new ReflectionClass($schema)->getAttributes(Schema::class) === []) {
            throw new RuntimeException("No enum carrying the #[Schema] attribute was found at [{$schema}].");
        }

        $trait = Config::string('db-model.trait', HasColumnAttribute::class);

        if (! trait_exists($trait)) {
            throw new RuntimeException("The configured [db-model.trait] is not a trait: [{$trait}].");
        }

        return new self($schema, $namespace, Config::string('db-model.path').'/'.$name, $trait, self::implemented(), DataSettings::make(Config::get('db-model.data')));
    }

    /** @return list<class-string> */
    private static function implemented(): array
    {
        $interfaces = [];

        foreach (Installer::interfaces(Config::get('db-model.implements')) as $interface) {
            if (! interface_exists($interface)) {
                throw new RuntimeException("The configured [db-model.implements] is not an interface: [{$interface}].");
            }

            $interfaces[] = $interface;
        }

        return $interfaces;
    }

    /** The namespace of the data classes, which is that of the enums unless another is configured. */
    public function dataNamespace(): string
    {
        return $this->placed($this->DataSettings?->namespace) ?? $this->namespace;
    }

    /** The directory of the data classes, which is that of the enums unless another is configured. */
    public function dataDirectory(): string
    {
        return $this->placed($this->DataSettings?->path) ?? $this->directory;
    }

    private function placed(?string $place): ?string
    {
        return $place === null ? null : str_replace('{schema}', class_basename($this->schema), $place);
    }

    /** The digits a name may begin with, in words, as PHP does not let an identifier begin with a digit. */
    private const array digits = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];

    /** A leading number is spelled out, and the letter after it capitalized: `404_redirect` is `FourZeroFour_redirect`, `4q_send_status` is `FourQ_send_status`. */
    public static function identifier(string $name): string
    {
        return preg_match('/^(\d+)(.*)$/s', $name, $match) === 1
            ? implode('', array_map(static fn (string $digit): string => self::digits[(int) $digit], str_split($match[1])))
                .ucfirst($match[2])
            : $name;
    }

    /** The words PHP does not let a class constant, enum case or class be named, which take an underscore: `class` is `class_`. */
    private const array reserved = ['class'];

    /** A name written as a class constant, enum case or class, which PHP reserves `class` from. A column named `class` is `class_`. */
    public static function member(string $name): string
    {
        $identifier = self::identifier($name);

        return in_array(strtolower($identifier), self::reserved, true) ? $identifier.'_' : $identifier;
    }

    public function className(string $table): string
    {
        return self::member(Str::studly($table));
    }

    public function path(string $table): string
    {
        return $this->directory.'/'.$this->className($table).'.php';
    }

    /** @return array<string, TableDefinition> */
    public function tables(): array
    {
        $tables = [];

        foreach (glob($this->directory.'/*.php') ?: [] as $file) {
            $class = $this->namespace.'\\'.basename($file, '.php');

            if (! class_exists($class) || new ReflectionClass($class)->getAttributes(Table::class) === []) {
                continue;
            }

            $Reflection = new ReflectionClass($class);
            $attributes = $Reflection->getAttributes(Table::class);
            $columns = [];

            foreach ($Reflection->getReflectionConstants() as $Constant) {
                foreach ($Constant->getAttributes(Column::class) as $Attribute) {
                    $ColumnDefinition = ColumnDefinition::fromAttributes($Attribute->newInstance()->attributes);
                    $columns[$ColumnDefinition->name] = $ColumnDefinition;
                }
            }

            $TableDefinition = TableDefinition::fromAttributes($attributes[0]->newInstance()->attributes, $columns);
            $tables[$TableDefinition->name] = $TableDefinition;
        }

        ksort($tables);

        return $tables;
    }
}
