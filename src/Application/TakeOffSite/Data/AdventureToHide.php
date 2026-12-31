<?php

declare(strict_types=1);

namespace App\Application\TakeOffSite\Data;

final readonly class AdventureToHide
{
    /** @param string $id of a trip or a trail */
    public function __construct(public string $id)
    {
    }
}
