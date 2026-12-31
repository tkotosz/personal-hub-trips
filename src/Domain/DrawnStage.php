<?php

declare(strict_types=1);

namespace App\Domain;

/** A stage of a trail as its file has it: any number of points, any distance apart. */
final readonly class DrawnStage
{
    /**
     * @param ?int $number null: the file gives none
     * @param list<array{float, float, ?float}> $points latitude and longitude in degrees, height in meters
     */
    public function __construct(public ?int $number, public string $name, public array $points)
    {
    }
}
