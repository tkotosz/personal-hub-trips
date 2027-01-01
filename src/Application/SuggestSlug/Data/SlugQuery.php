<?php

declare(strict_types=1);

namespace App\Application\SuggestSlug\Data;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;

final readonly class SlugQuery
{
    public function __construct(public ShownTrip|ShownTrail|ShownLake $shown)
    {
    }
}
