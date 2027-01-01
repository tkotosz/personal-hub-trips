<?php

declare(strict_types=1);

namespace App\Application\ShowLakes;

use App\Application\ShowLakes\Component\AskServices;
use App\Application\ShowLakes\Component\FindThem;
use App\Application\ShowLakes\Component\KeepNewLaps;
use App\Application\ShowLakes\Component\PutTogether;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the lakes worth riding around, or one of them, with their laps. Those that are new are found now. */
final readonly class ShowLakes
{
    /** @return Pipeline<LakesQuery, ShownLakes, NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LakesQuery::class, 'Show lakes')
            ->pipe(FindThem::class)
            ->pipe(AskServices::class)
            ->pipe(KeepNewLaps::class)
            ->pipe(PutTogether::class);
    }
}
