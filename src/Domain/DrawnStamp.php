<?php

declare(strict_types=1);

namespace App\Domain;

/** A stamping point of a trail as its file has it. */
final readonly class DrawnStamp
{
    public function __construct(public string $name, public float $latitude, public float $longitude)
    {
    }
}
