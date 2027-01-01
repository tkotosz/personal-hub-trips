<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ShowLakes;
use App\Domain\AdventureKind;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a lake; nothing else is taken. */
final readonly class ShowItAsLake
{
    /** @return Pipeline<AdventureQuery, ShownLake, NotAccepted|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureQuery::class, 'Show it as a lake')
            ->pipe(static fn (AdventureQuery $query): LakesQuery|NotAccepted
                => $query->adventure->kind === AdventureKind::Lake
                    ? new LakesQuery($query->adventure->asString(), withPhotos: true, withPhotoCounts: false)
                    : new NotAccepted('no lake'))
            ->pipe(ShowLakes::class)
            ->pipe(static fn (ShownLakes $shown): ShownLake|NoSuchLake => $shown->lakes[0] ?? new NoSuchLake());
    }
}
