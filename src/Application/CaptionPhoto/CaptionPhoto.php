<?php

declare(strict_types=1);

namespace App\Application\CaptionPhoto;

use App\Application\CaptionPhoto\Component\WriteCaption;
use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner writes what stands under a photo of a trip. */
final readonly class CaptionPhoto
{
    /** @return Pipeline<CaptionToWrite, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CaptionToWrite::class, 'Caption photo')
            ->pipe(WriteCaption::class);
    }
}
