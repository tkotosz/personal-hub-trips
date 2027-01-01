<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\FindTrail;
use App\Application\PhotosFor;
use App\Application\ShowTrail\Data\CountedTrail;
use App\Domain\HubId;
use App\Domain\NoSuchTrail;
use App\Domain\Photos;
use App\Domain\PickedPhotos;
use App\Domain\Trail;

/**
 * Suggests photos for the outings the owner chose none for, as on the page of a trip: when the page is looked at, once
 * for the photos there are.
 */
final readonly class SuggestPhotos
{
    public function __construct(private Photos $photos, private PhotosFor $suggest, private FindTrail $find)
    {
    }

    public function __invoke(CountedTrail $counted): CountedTrail|NoSuchTrail
    {
        $due = [];
        foreach ($counted->outings as $outing) {
            $id = $outing->activity->id->asString();
            $picked = $counted->trail->answer($outing->activity->id)?->photos;
            if (PickedPhotos::areDue($picked, $counted->counts[$id], $counted->measured->photosSeen)) {
                $due[$id] = [$outing->activity->span(), $counted->counts[$id]];
            }
        }
        if ($due === []) {
            return $counted;
        }
        $suggestions = $this->suggest->spans($due);

        $id = $counted->trail->id->asString();
        $trail = $this->find->change($id, static function (Trail $trail) use ($suggestions): Trail {
            foreach ($suggestions as $activity => $suggested) {
                $answer = $trail->answer(HubId::fromTrusted($activity));
                // the owner may have chosen in the meantime
                if ($answer !== null && $answer->photos?->isChosen() !== true) {
                    $trail = $trail->answered($answer->showing($suggested));
                }
            }

            return $trail;
        });

        return $trail instanceof Trail
            ? $counted->showing($trail, $this->photos->of($trail->photos()))
            : $trail;
    }
}
