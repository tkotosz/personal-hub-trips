<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\FindTrail;
use App\Application\FindTrip;
use App\Application\ShowOnSite\Data\Checked;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\Trail;
use App\Domain\Trip;

/**
 * The suggested photos the owner saw are their choice from now on. Before the page is made anew: that suggests others
 * when more photos came since. Only the app knows what they saw: a suggestion can change without them looking.
 */
final readonly class SettlePhotos
{
    public function __construct(private FindTrip $trips, private FindTrail $trails)
    {
    }

    public function __invoke(Checked $checked): Checked|NoSuchTrip|NoSuchTrail
    {
        if ($checked->photos === []) {
            return $checked;
        }
        $id = $checked->adventure->asString();
        $settled = $checked->adventure->isTrail
            ? $this->trails->change($id, static fn (Trail $trail): Trail => $trail->withPhotosSeen($checked->photos))
            : $this->trips->change($id, static fn (Trip $trip): Trip => $trip->withPhotosSeen($checked->photos));

        return $settled instanceof NoSuchTrip || $settled instanceof NoSuchTrail ? $settled : $checked;
    }
}
