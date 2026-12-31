<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\Trail;

/** A trail as it is after photos were suggested, and how many photos each of its outings has. */
final readonly class CountedTrail
{
    /** @param array<string, int> $photos by the activity's id */
    public function __construct(public Trail $trail, public MeasuredTrail $measured, public array $photos)
    {
    }
}
