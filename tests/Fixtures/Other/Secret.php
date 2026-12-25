<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel\Tests\Fixtures\Other;

/** Stands in for a class whose name another one has. */
final readonly class Secret
{
    public function __construct(public string $value) {}

    public static function from(string $value): self
    {
        return new self($value);
    }
}
