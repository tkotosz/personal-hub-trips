<?php

declare(strict_types=1);

namespace App\Application\ShowTrail;

use App\Application\ShowTrail\Component\AskServices;
use App\Application\ShowTrail\Component\FindIt;
use App\Application\ShowTrail\Component\Measure;
use App\Application\ShowTrail\Component\PutTogether;
use App\Application\ShowTrail\Component\SuggestPhotos;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Domain\NoSuchTrail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: everything on a trail's page: how far it is, its outings, and what may be one of them. */
final readonly class ShowTrail
{
    /** @return Pipeline<TrailQuery, ShownTrail, NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrailQuery::class, 'Show trail')
            ->pipe(FindIt::class)
            ->pipe(Measure::class)
            ->pipe(AskServices::class)
            ->pipe(SuggestPhotos::class)
            ->pipe(PutTogether::class);
    }
}
