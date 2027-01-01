<?php

declare(strict_types=1);

namespace App\Application\AllowDaysOff;

use App\Application\AllowDaysOff\Component\KeepThem;
use App\Application\AllowDaysOff\Data\DaysToAllow;
use App\Domain\Plan\PlanMistakes;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says how many days off work they have in a year. */
final readonly class AllowDaysOff
{
    /** @return Pipeline<DaysToAllow, DaysToAllow, PlanMistakes|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DaysToAllow::class, 'Allow days off')
            ->pipe(KeepThem::class);
    }
}
