<?php

declare(strict_types=1);

namespace App\Domain;

/** How far a trip or a trail is. */
enum AdventureState: string
{
    case Planned = 'PLANNED';
    case Ongoing = 'ONGOING';
    case Finished = 'FINISHED';
}
