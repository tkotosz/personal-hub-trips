<?php

declare(strict_types=1);

namespace App\Application\MakeGarminFile\Data;

final readonly class GarminFile
{
    public function __construct(public string $gpx)
    {
    }
}
