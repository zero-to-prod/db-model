<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel;

use ReflectionEnum;

/** The column types a table enum may declare, and what each one maps onto. */
enum ColumnType: string
{
    #[PhpType(PhpType::string)]
    case varchar = 'varchar';
    #[PhpType(PhpType::string)]
    case mediumtext = 'mediumtext';
    #[PhpType(PhpType::string)]
    case text = 'text';
    #[PhpType(PhpType::string)]
    case longtext = 'longtext';
    #[PhpType(PhpType::int)]
    case tinyint = 'tinyint';
    #[PhpType(PhpType::int)]
    case int = 'int';
    #[PhpType(PhpType::int)]
    case bigint = 'bigint';
    #[PhpType(PhpType::DateTimeInterface)]
    case timestamp = 'timestamp';
    #[PhpType(PhpType::string)]
    case char = 'char';
    #[PhpType(PhpType::string)]
    case json = 'json';
    #[PhpType(PhpType::string)]
    case jsonb = 'jsonb';
    #[PhpType(PhpType::string)]
    case uuid = 'uuid';
    #[PhpType(PhpType::int)]
    case smallint = 'smallint';
    #[PhpType(PhpType::int)]
    case mediumint = 'mediumint';
    #[PhpType(PhpType::bool)]
    case boolean = 'boolean';
    #[PhpType(PhpType::float)]
    case float = 'float';
    #[PhpType(PhpType::float)]
    case double = 'double';
    /** A string, which is how it arrives without losing precision. */
    #[PhpType(PhpType::string)]
    case decimal = 'decimal';
    #[PhpType(PhpType::DateTimeInterface)]
    case date = 'date';
    #[PhpType(PhpType::DateTimeInterface)]
    case datetime = 'datetime';
    #[PhpType(PhpType::DateTimeInterface)]
    case timestamptz = 'timestamptz';
    #[PhpType(PhpType::string)]
    case time = 'time';
    #[PhpType(PhpType::string)]
    case timetz = 'timetz';
    /** Carried as its string. The values the enum allows are not declared here. */
    #[PhpType(PhpType::string)]
    case enum = 'enum';
    /** Carried as its comma-separated string. The values the set allows are not declared here. */
    #[PhpType(PhpType::string)]
    case set = 'set';
    #[PhpType(PhpType::string)]
    case tinytext = 'tinytext';
    #[PhpType(PhpType::string)]
    case binary = 'binary';
    #[PhpType(PhpType::string)]
    case blob = 'blob';
    #[PhpType(PhpType::string)]
    case mediumblob = 'mediumblob';
    #[PhpType(PhpType::string)]
    case longblob = 'longblob';

    /** The native PHP type that carries this column type. */
    public function php(): string
    {
        return new ReflectionEnum(self::class)
            ->getCase($this->name)
            ->getAttributes(PhpType::class)[0]
            ->newInstance()
            ->type;
    }

    /** The validation rule that constrains a value of this column type. */
    public function rule(): string
    {
        return match (true) {
            $this === self::uuid => 'uuid',
            $this === self::decimal => 'numeric',
            default => match ($this->php()) {
                PhpType::int => 'integer',
                PhpType::float => 'numeric',
                PhpType::bool => 'boolean',
                PhpType::DateTimeInterface => 'date',
                default => 'string',
            },
        };
    }
}
