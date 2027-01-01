<?php

declare(strict_types=1);

namespace App\Application\ChooseLapPhotos;

use App\Application\ChooseLapPhotos\Component\CheckPhotos;
use App\Application\ChooseLapPhotos\Component\ShowThem;
use App\Application\ChooseLapPhotos\Data\LapPhotos;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses which photos of a lap are on the lake's page. */
final readonly class ChooseLapPhotos
{
    /** @return Pipeline<LapPhotos, Lake, InvalidValue|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LapPhotos::class, 'Choose lap photos')
            ->pipe(CheckPhotos::class)
            ->pipe(ShowThem::class);
    }
}
