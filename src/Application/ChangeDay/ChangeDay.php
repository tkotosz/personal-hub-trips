<?php

declare(strict_types=1);

namespace App\Application\ChangeDay;

use App\Application\ChangeDay\Component\ApplyChange;
use App\Application\ChangeDay\Data\DayChange;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner writes a title or a note for a day of a trip. */
final readonly class ChangeDay
{
    /** @return Pipeline<DayChange, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DayChange::class, 'Change day')
            ->pipe(ApplyChange::class);
    }
}
