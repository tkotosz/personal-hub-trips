<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\Trail;
use App\Domain\TrailLine;

final readonly class FoundTrail
{
    public function __construct(public Trail $trail, public TrailLine $line)
    {
    }
}
