<?php

declare(strict_types=1);

namespace App\Application\SaveLakeList;

use App\Application\SaveLakeList\Component\KeepIt;
use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Domain\InvalidValue;
use App\Domain\SiteLakeList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: what the list of the lakes is called, and whether it is on the owner's site. Taken off, it is gone at
 * once. Put on, visitors see it once the worker has asked the services, which takes seconds (`RenewSiteLakes`).
 */
final readonly class SaveLakeList
{
    /** @return Pipeline<LakeListToSave, SiteLakeList, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LakeListToSave::class, 'Save lake list')
            ->pipe(KeepIt::class);
    }
}
