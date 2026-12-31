<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite;

use App\Application\ShowAdventure\ShowAdventure;
use App\Application\ShowOnSite\Component\Check;
use App\Application\ShowOnSite\Component\PutOn;
use App\Application\ShowOnSite\Component\SettlePhotos;
use App\Application\ShowOnSite\Data\AdventureToPutOn;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\Checked;
use App\Domain\AdventureId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\SitePage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: a trip or a trail is on the owner's site from now on, or is shown there in another way. The photos its
 * page showed the last time are the owner's choice from then on.
 */
final readonly class ShowOnSite
{
    /** @return Pipeline<AdventureToShow, SitePage, InvalidValue|NoSuchAdventure|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureToShow::class, 'Show on site')
            ->pipe(Check::class)
            ->pipe(SettlePhotos::class)
            ->pipe(Pipeline::all([
                'checked' => Pipeline::for(Checked::class),
                'shown' => Pipeline::for(Checked::class, 'Its page')
                    ->pipe(static fn (Checked $checked): AdventureId => $checked->adventure)
                    ->pipe(ShowAdventure::class),
            ], into: AdventureToPutOn::class))
            ->pipe(PutOn::class)
            // removed in the meantime
            ->pipeError(static fn (NoSuchTrip|NoSuchTrail $gone): NoSuchAdventure => new NoSuchAdventure());
    }
}
