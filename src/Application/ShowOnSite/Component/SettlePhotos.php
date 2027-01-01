<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\FindTrail;
use App\Application\FindTrip;
use App\Application\ShowOnSite\Data\Checked;
use App\Domain\AdventureKind;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\Trail;
use App\Domain\Trip;

/**
 * The suggested photos the owner saw are their choice from now on. Only the app knows what they saw: a suggestion can
 * change without them looking. Only of what is on the site: putting one there for the first time can still be refused
 * or fail, and then nothing has changed (`PutOn` has this done after it).
 */
final readonly class SettlePhotos
{
    public function __construct(private FindTrip $trips, private FindTrail $trails)
    {
    }

    public function __invoke(Checked $checked): Checked|NoSuchTrip|NoSuchTrail
    {
        if ($checked->page === null || $checked->photos === []) {
            return $checked;
        }
        $id = $checked->adventure->asString();
        $settled = match ($checked->adventure->kind) {
            AdventureKind::Trip => $this->trips->change(
                $id,
                static fn (Trip $trip): Trip => $trip->withPhotosSeen($checked->photos),
            ),
            AdventureKind::Trail => $this->trails->change(
                $id,
                static fn (Trail $trail): Trail => $trail->withPhotosSeen($checked->photos),
            ),
            // no photos are suggested for a lap
            AdventureKind::Lake => null,
        };

        return $settled instanceof NoSuchTrip || $settled instanceof NoSuchTrail ? $settled : $checked;
    }
}
