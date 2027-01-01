<?php

declare(strict_types=1);

namespace App\Application\TakeOffSite\Data;

final readonly class AdventureToHide
{
    /** @param string $id of a trip, a trail or a lake */
    public function __construct(public string $id)
    {
    }
}
