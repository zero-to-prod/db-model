<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel\Tests\Fixtures;

/** Stands in for a class an application reads a column as. */
final readonly class Secret
{
    public function __construct(public string $value) {}

    public static function from(string $value): self
    {
        return new self($value);
    }
}
