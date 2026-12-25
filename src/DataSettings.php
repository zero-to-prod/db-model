<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel;

use RuntimeException;
use Zerotoprod\DataModel\DataModel;

/**
 * The `db-model.data` configuration, checked.
 *
 * @internal
 */
final readonly class DataSettings
{
    private const string trait = DataModel::class;

    private const array keys = ['suffix', 'namespace', 'path', 'trait', 'attribute', 'except', 'types'];

    /**
     * @param  string|null  $namespace  Where the classes live, null for beside the enums
     * @param  string|null  $path  The directory of that namespace, null when it is
     * @param  string|null  $attribute  The attribute that takes the column's case, null to write none
     * @param  list<string>  $except  The tables given no data class
     * @param  array<string, string>  $types  The class a column is read as, by `table.column`
     */
    private function __construct(
        public string $suffix,
        public ?string $namespace,
        public ?string $path,
        public string $trait,
        public ?string $attribute,
        public array $except,
        public array $types,
    ) {}

    /** Null, when data classes are not configured. */
    public static function make(mixed $value): ?self
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            throw new RuntimeException('The configured [db-model.data] is neither null nor an array.');
        }

        // A misspelt `types` would otherwise quietly type a sensitive column as a string.
        $unknown = array_diff(array_keys($value), self::keys);

        if ($unknown !== []) {
            throw new RuntimeException('The configured [db-model.data] has no setting named ['.implode('], [', $unknown).'].');
        }

        $suffix = $value['suffix'] ?? 'Data';

        // Without one, a table whose name has no plural would share a file with its enum.
        if (! is_string($suffix) || preg_match('/^\w+$/', $suffix) !== 1) {
            throw new RuntimeException('The configured [db-model.data.suffix] cannot end a class name.');
        }

        $trait = self::name($value['trait'] ?? self::trait);

        if (! trait_exists($trait)) {
            throw new RuntimeException("The configured [db-model.data.trait] is not a trait: [{$trait}].");
        }

        $attribute = isset($value['attribute']) ? self::name($value['attribute']) : null;

        if ($attribute !== null && ! class_exists($attribute)) {
            throw new RuntimeException("The configured [db-model.data.attribute] is not a class: [{$attribute}].");
        }

        [$namespace, $path] = self::place($value['namespace'] ?? null, $value['path'] ?? null);

        return new self($suffix, $namespace, $path, $trait, $attribute, self::except($value['except'] ?? []), self::types($value['types'] ?? []));
    }

    /** @return array{string, string}|array{null, null} */
    private static function place(mixed $namespace, mixed $path): array
    {
        if ($namespace === null && $path === null) {
            return [null, null];
        }

        // One without the other would put classes where their namespace does not lead.
        if (! is_string($namespace) || ! is_string($path) || trim($namespace, '\\') === '' || rtrim($path, '/') === '') {
            throw new RuntimeException('The configured [db-model.data.namespace] and [db-model.data.path] are set together, or not at all.');
        }

        return [trim($namespace, '\\'), rtrim($path, '/')];
    }

    /** @return list<string> */
    private static function except(mixed $value): array
    {
        $tables = is_array($value) ? array_values(array_filter($value, is_string(...))) : [];

        if (! is_array($value) || count($tables) !== count($value)) {
            throw new RuntimeException('The configured [db-model.data.except] is not a list of table names.');
        }

        return $tables;
    }

    /** @return array<string, string> */
    private static function types(mixed $value): array
    {
        if (! is_array($value)) {
            throw new RuntimeException('The configured [db-model.data.types] is not an array of classes by [table.column].');
        }

        $types = [];

        foreach ($value as $column => $type) {
            $class = self::name($type);

            if (! class_exists($class) && ! interface_exists($class)) {
                throw new RuntimeException("The configured [db-model.data.types] names no class for [{$column}]: [{$class}].");
            }

            $types[(string) $column] = $class;
        }

        return $types;
    }

    private static function name(mixed $value): string
    {
        return is_string($value) ? ltrim(trim($value), '\\') : get_debug_type($value);
    }
}
