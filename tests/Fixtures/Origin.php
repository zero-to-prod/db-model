<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel\Tests\Fixtures;

use Attribute;
use BackedEnum;

/** Stands in for the attribute an application puts on the properties of its data classes. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Origin
{
    public function __construct(public BackedEnum $column) {}
}
