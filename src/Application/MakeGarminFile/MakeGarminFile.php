<?php

declare(strict_types=1);

namespace App\Application\MakeGarminFile;

use App\Application\MakeGarminFile\Component\MakeIt;
use App\Application\MakeGarminFile\Data\GarminFile;
use App\Application\MakeGarminFile\Data\WayFile;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the GPX file of a planned way as Garmin needs it, made when it is asked for. */
final readonly class MakeGarminFile
{
    /** @return Pipeline<WayFile, GarminFile, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WayFile::class, 'Make Garmin file')
            ->pipe(MakeIt::class);
    }
}
