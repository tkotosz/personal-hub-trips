<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\InvalidValue;

/** A GPX file given for a way. */
final readonly class GpxFile
{
    /** @param DrawnWay|InvalidValue $way what is drawn from it, or why nothing can be */
    public function __construct(public string $id, public ?string $name, public DrawnWay|InvalidValue $way)
    {
    }
}
