<?php

declare(strict_types=1);

namespace App\Application\AddLap;

use App\Application\AddLap\Component\CheckRides;
use App\Application\AddLap\Component\KeepLap;
use App\Application\AddLap\Data\LapToAdd;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner adds a lap the hub did not find. */
final readonly class AddLap
{
    /** @return Pipeline<LapToAdd, Lake, InvalidValue|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LapToAdd::class, 'Add lap')
            ->pipe(CheckRides::class)
            ->pipe(KeepLap::class);
    }
}
