<?php

declare(strict_types=1);

namespace App\Application\DrawTrail;

use App\Application\DrawTrail\Component\GiveItALine;
use App\Application\DrawTrail\Data\TrailToDraw;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a trail gets another line, as those who look after it changed its way. */
final readonly class DrawTrail
{
    /** @return Pipeline<TrailToDraw, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrailToDraw::class, 'Draw trail')
            ->pipe(GiveItALine::class);
    }
}
