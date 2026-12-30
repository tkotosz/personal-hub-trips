<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos;

use App\Application\ChoosePhotos\Component\CheckPhotos;
use App\Application\ChoosePhotos\Component\ShowThem;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses which photos of a day are on the trip's page. */
final readonly class ChoosePhotos
{
    /** @return Pipeline<PhotosToShow, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotosToShow::class, 'Choose photos')
            ->pipe(CheckPhotos::class)
            ->pipe(ShowThem::class);
    }
}
