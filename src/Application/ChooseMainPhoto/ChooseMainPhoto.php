<?php

declare(strict_types=1);

namespace App\Application\ChooseMainPhoto;

use App\Application\ChooseMainPhoto\Component\MakeItMain;
use App\Application\ChooseMainPhoto\Data\MainPhoto;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses the large photo of a day of a trip. The cover of the trip is a choice of its own. */
final readonly class ChooseMainPhoto
{
    /** @return Pipeline<MainPhoto, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MainPhoto::class, 'Choose main photo')
            ->pipe(MakeItMain::class);
    }
}
