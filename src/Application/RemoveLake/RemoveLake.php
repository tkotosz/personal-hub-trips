<?php

declare(strict_types=1);

namespace App\Application\RemoveLake;

use App\Application\RemoveLake\Component\ForgetLake;
use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\Data\RemovedLake;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a lake is taken off the list, with all that was said about its laps. */
final readonly class RemoveLake
{
    /** @return Pipeline<LakeToRemove, RemovedLake, NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LakeToRemove::class, 'Remove lake')
            ->pipe(ForgetLake::class);
    }
}
