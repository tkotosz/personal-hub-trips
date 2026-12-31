<?php

declare(strict_types=1);

namespace App\Application\CreateTrail;

use App\Application\CreateTrail\Component\MakeTrail;
use App\Application\CreateTrail\Data\TrailToCreate;
use App\Domain\InvalidValue;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a new trail, from a name and the file with its line. */
final readonly class CreateTrail
{
    /** @return Pipeline<TrailToCreate, Trail, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrailToCreate::class, 'Create trail')
            ->pipe(MakeTrail::class);
    }
}
