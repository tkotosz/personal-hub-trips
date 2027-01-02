<?php

declare(strict_types=1);

namespace App\Application\MakeGarminFile\Data;

final readonly class WayFile
{
    /** @param string $fileId that of a way of the trip's plan */
    public function __construct(public string $trip, public string $fileId)
    {
    }
}
