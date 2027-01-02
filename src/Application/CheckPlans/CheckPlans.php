<?php

declare(strict_types=1);

namespace App\Application\CheckPlans;

use App\Application\CheckPlans\Component\ReadAgain;
use App\Application\CheckPlans\Data\CheckedPlans;
use App\Application\CheckPlans\Data\PlansToCheck;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: whether what is kept of the ways of all plans is what their GPX files say. It changes nothing. */
final readonly class CheckPlans
{
    /** @return Pipeline<PlansToCheck, CheckedPlans, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlansToCheck::class, 'Check plans')
            ->pipe(ReadAgain::class);
    }
}
