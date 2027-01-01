<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Data;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureId;

/** What a copy was made of. */
final readonly class RenewedCopy
{
    public function __construct(public AdventureId $adventure, public ShownTrip|ShownTrail|ShownLake|NotMade $made)
    {
    }
}
