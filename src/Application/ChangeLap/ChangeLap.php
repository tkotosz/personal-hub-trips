<?php

declare(strict_types=1);

namespace App\Application\ChangeLap;

use App\Application\ChangeLap\Component\ApplyChange;
use App\Application\ChangeLap\Data\LapChange;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says that a lap was none or was one after all, what it is called, or why it is no record. */
final readonly class ChangeLap
{
    /** @return Pipeline<LapChange, Lake, InvalidValue|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LapChange::class, 'Change lap')
            ->pipe(ApplyChange::class);
    }
}
