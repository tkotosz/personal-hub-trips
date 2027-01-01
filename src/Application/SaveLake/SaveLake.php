<?php

declare(strict_types=1);

namespace App\Application\SaveLake;

use App\Application\SaveLake\Component\AskActivities;
use App\Application\SaveLake\Component\CheckValues;
use App\Application\SaveLake\Component\KeepIt;
use App\Application\SaveLake\Data\LakeToSave;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a lake is put on the list, or changed. */
final readonly class SaveLake
{
    /** @return Pipeline<LakeToSave, Lake, InvalidValue|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LakeToSave::class, 'Save lake')
            ->pipe(CheckValues::class)
            ->pipe(AskActivities::class)
            ->pipe(KeepIt::class);
    }
}
