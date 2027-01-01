<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/** A GPX file given for a way, with what is drawn from it. */
final readonly class GpxFile
{
    public function __construct(public string $id, public ?string $name, public DrawnWay $way)
    {
    }
}
