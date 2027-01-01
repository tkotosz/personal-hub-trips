<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite;

use App\Application\ReadThumbnails;
use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowAdventure\ShowAdventure;
use App\Application\ShowOnSite\Component\Check;
use App\Application\ShowOnSite\Component\KeepSettings;
use App\Application\ShowOnSite\Component\PutOn;
use App\Application\ShowOnSite\Component\SettlePhotos;
use App\Application\ShowOnSite\Data\AdventureToPutOn;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\Checked;
use App\Application\ShowOnSite\Data\NoAnswer;
use App\Application\ShowOnSite\Data\OnSite;
use App\Domain\InvalidValue;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchLake;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: a trip, a trail or the page of a lake is on the owner's site from now on, or is shown there in another
 * way. The suggested photos its page shows the owner now are their choice from then on. How one that is there is shown
 * changes first, and stays changed when the other services do not answer after that. Of one that is not there nothing
 * changes until it is.
 */
final readonly class ShowOnSite
{
    /** @return Pipeline<AdventureToShow, OnSite, InvalidValue|NoSuchAdventure|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureToShow::class, 'Show on site')
            ->pipe(Check::class)
            ->pipe(KeepSettings::class)
            ->pipe(SettlePhotos::class)
            ->pipe(Pipeline::all([
                'checked' => Pipeline::for(Checked::class),
                'shown' => Pipeline::for(Checked::class, 'Its page')
                    ->pipe(static fn (Checked $checked): AdventureQuery
                        => new AdventureQuery($checked->adventure, $checked->photos))
                    ->pipe(ShowAdventure::class)
                    ->pipe(ReadThumbnails::class)
                    ->pipeError(static fn (BrokenPipe $why): NoAnswer => new NoAnswer($why)),
            ], into: AdventureToPutOn::class))
            ->pipe(PutOn::class)
            // removed in the meantime
            ->pipeError(static fn (NoSuchTrip|NoSuchTrail|NoSuchLake $gone): NoSuchAdventure => new NoSuchAdventure());
    }
}
