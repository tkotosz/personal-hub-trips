<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

use App\Domain\Share;
use App\Domain\Trip;

final readonly class FoundTrip
{
    /** @param ?Share $share null when only the owner sees it */
    public function __construct(public Trip $trip, public ?Share $share)
    {
    }
}
