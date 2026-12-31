<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures\ReadModel;

use App\Domain\TrailKind;
use App\Domain\TrailProgress;

/** What the list says about a trail only. */
final readonly class ListedTrail
{
    public function __construct(public TrailKind $kind, public float $meters, public TrailProgress $progress)
    {
    }
}
