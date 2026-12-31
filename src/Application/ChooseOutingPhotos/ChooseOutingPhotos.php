<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos;

use App\Application\ChooseOutingPhotos\Component\CheckPhotos;
use App\Application\ChooseOutingPhotos\Component\ShowThem;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses which photos of an outing are on the trail's page. */
final readonly class ChooseOutingPhotos
{
    /** @return Pipeline<OutingPhotos, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OutingPhotos::class, 'Choose outing photos')
            ->pipe(CheckPhotos::class)
            ->pipe(ShowThem::class);
    }
}
