<?php

declare(strict_types=1);

namespace App\Application\ChangeTrail;

use App\Application\ChangeTrail\Component\ApplyChange;
use App\Application\ChangeTrail\Data\TrailChange;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner changes what a trail is called, says or shows first. */
final readonly class ChangeTrail
{
    /** @return Pipeline<TrailChange, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrailChange::class, 'Change trail')
            ->pipe(ApplyChange::class);
    }
}
