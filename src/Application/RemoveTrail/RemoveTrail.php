<?php

declare(strict_types=1);

namespace App\Application\RemoveTrail;

use App\Application\RemoveTrail\Component\ForgetTrail;
use App\Application\RemoveTrail\Data\RemovedTrail;
use App\Application\RemoveTrail\Data\TrailToRemove;
use App\Domain\NoSuchTrail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a trail with all that was said about it is removed. */
final readonly class RemoveTrail
{
    /** @return Pipeline<TrailToRemove, RemovedTrail, NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrailToRemove::class, 'Remove trail')
            ->pipe(ForgetTrail::class);
    }
}
