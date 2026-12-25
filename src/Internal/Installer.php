<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel\Internal;

use Closure;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZeroToProd\DbModel\HasColumnAttribute;
use ZeroToProd\DbModel\SchemaRenderer;

/** @internal */
final class Installer
{
    /** Words PHP does not allow as the name of an enum, of which `public` is the usual PostgreSQL schema. */
    private const array reserved = [
        'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
        'continue', 'declare', 'default', 'do', 'echo', 'else', 'elseif', 'empty', 'enum', 'eval', 'exit', 'extends',
        'false', 'final', 'finally', 'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if',
        'implements', 'include', 'instanceof', 'insteadof', 'int', 'interface', 'isset', 'iterable', 'list',
        'match', 'mixed', 'namespace', 'never', 'new', 'null', 'object', 'or', 'parent', 'print', 'private',
        'protected', 'public', 'readonly', 'require', 'return', 'self', 'static', 'string', 'switch', 'throw',
        'trait', 'true', 'try', 'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
    ];

    public static function path(): string
    {
        return config_path('db-model.php');
    }

    /** @param  list<string>  $implements  The interfaces every generated table enum implements */
    public static function configuration(string $namespace, string $path, string $trait, array $implements, bool $mcp, string $handle): string
    {
        return str_replace([
            "'App\\\\Sources\\\\Db'",
            "app_path('Sources/Db')",
            'use '.HasColumnAttribute::class.';',
            'HasColumnAttribute::class',
            "'implements' => null,",
            "'enabled' => true,",
            "'handle' => 'db-model',",
            "'data' => null,",
        ], [
            var_export($namespace, true),
            self::expression($path),
            self::uses($trait, $implements),
            class_basename($trait).'::class',
            "'implements' => ".self::implemented($implements).',',
            "'enabled' => ".var_export($mcp, true).',',
            "'handle' => ".var_export($handle, true).',',
            // Not asked about, so what is configured is kept.
            "'data' => ".self::export(Config::get('db-model.data')).',',
        ], File::get(dirname(__DIR__, 2).'/config/db-model.php'));
    }

    /** A setting as the configuration file should express it. */
    private static function export(mixed $value, string $indent = '    '): string
    {
        if (is_string($value) && str_contains($value, '\\') && (class_exists($value) || interface_exists($value) || trait_exists($value))) {
            return '\\'.ltrim($value, '\\').'::class';
        }

        if (! is_array($value)) {
            return $value === null ? 'null' : var_export($value, true);
        }

        if ($value === []) {
            return '[]';
        }

        $lines = [];

        foreach ($value as $key => $item) {
            $lines[] = $indent.'    '.(array_is_list($value) ? '' : var_export($key, true).' => ').($key === 'path' && is_string($item) ? self::expression(self::relative($item)) : self::export($item, $indent.'    ')).',';
        }

        return "[\n".implode("\n", $lines)."\n".$indent.']';
    }

    /** @param  list<string>  $implements */
    public static function apply(string $namespace, string $path, string $trait, array $implements): void
    {
        Config::set('db-model.namespace', $namespace);
        Config::set('db-model.path', self::absolute($path));
        Config::set('db-model.trait', $trait);
        Config::set('db-model.implements', $implements);
    }

    /**
     * A configured or answered `implements` as the list of class names it names.
     *
     * @return list<string>
     */
    public static function interfaces(mixed $value): array
    {
        $names = match (true) {
            is_string($value) => [$value],
            is_array($value) => array_values(array_filter($value, is_string(...))),
            default => [],
        };

        return array_values(array_filter(
            array_map(static fn (string $name): string => trim(trim($name), '\\'), $names),
            static fn (string $name): bool => $name !== '',
        ));
    }

    /**
     * The import block the configuration file opens with.
     *
     * @param  list<string>  $implements
     */
    private static function uses(string $trait, array $implements): string
    {
        $uses = [$trait, ...$implements];

        sort($uses);

        return implode("\n", array_map(static fn (string $use): string => 'use '.$use.';', $uses));
    }

    /**
     * The `implements` key as the configuration file should express it.
     *
     * @param  list<string>  $implements
     */
    private static function implemented(array $implements): string
    {
        return match (count($implements)) {
            0 => 'null',
            1 => class_basename($implements[0]).'::class',
            default => '['.implode(', ', array_map(static fn (string $interface): string => class_basename($interface).'::class', $implements)).']',
        };
    }

    /** @return array{0: string, 1: string} The enum's name and what happened to it */
    public static function schema(string $namespace, string $database, string $collate): array
    {
        $enum = Str::studly($database);
        $enum = in_array(strtolower($enum), self::reserved, true) ? $enum.'Schema' : $enum;
        $directory = Config::string('db-model.path').'/'.$enum;

        File::ensureDirectoryExists($directory);

        $status = self::write(
            $directory.'/'.$enum.'.php',
            SchemaRenderer::render($namespace.'\\'.$enum, $enum, $database, $collate),
            static fn (): bool => true,
        );

        return [$enum, $status];
    }

    /**
     * @param  Closure(): bool  $overwrite  Consulted only when the file on disk says something else
     * @return 'created'|'unchanged'|'updated'|'kept'
     *
     * @throws FileNotFoundException
     */
    public static function write(string $file, string $contents, Closure $overwrite): string
    {
        $status = match (true) {
            ! File::exists($file) => 'created',
            File::get($file) === $contents => 'unchanged',
            $overwrite() => 'updated',
            default => 'kept',
        };

        if ($status === 'created' || $status === 'updated') {
            File::ensureDirectoryExists(dirname($file));
            File::put($file, $contents);
        }

        return $status;
    }

    /**
     * Every database on a MySQL connection, or schema on a PostgreSQL one, that
     * is not the server's own, mapped to its default collation.
     *
     * @return array<string, string>
     */
    public static function databases(string $connection): array
    {
        $databases = [];

        $Connection = DB::connection($connection);

        // Aliased, because MySQL answers information_schema in upper case.
        $rows = $Connection->getDriverName() === 'pgsql'
            ? $Connection->select(
                'select n.nspname as name, d.datcollate as collation from pg_namespace n'
                .' join pg_database d on d.datname = current_database()'
                ." where n.nspname not like 'pg!_%' escape '!' and n.nspname <> 'information_schema' order by n.nspname",
            )
            : $Connection->select(
                'select schema_name as name, default_collation_name as collation from information_schema.schemata'
                .' where schema_name not in (?, ?, ?, ?) order by schema_name',
                ['information_schema', 'mysql', 'performance_schema', 'sys'],
            );

        foreach ($rows as $row) {
            $values = array_map(strval(...), (array) $row);
            $databases[$values['name']] = $values['collation'];
        }

        return $databases;
    }

    /** The path as config/db-model.php should express it. */
    public static function expression(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'app/') => 'app_path('.var_export(substr($path, 4), true).')',
            str_starts_with($path, '/') => var_export($path, true),
            default => 'base_path('.var_export($path, true).')',
        };
    }

    public static function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }

    public static function absolute(string $path): string
    {
        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
