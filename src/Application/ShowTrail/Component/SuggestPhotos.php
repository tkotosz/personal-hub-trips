<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\FindTrail;
use App\Application\PhotosFor;
use App\Application\ShowTrail\Data\CountedTrail;
use App\Application\ShowTrail\Data\MeasuredTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Domain\NoSuchTrail;
use App\Domain\Photos;
use App\Domain\PickedPhotos;
use App\Domain\Span;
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

    public function __invoke(MeasuredTrail $measured): CountedTrail|NoSuchTrail
    {
        $counts = $this->photos->count(array_map(
            static fn (OnTrail $outing): Span => $outing->activity->span(),
            $measured->outings,
        ));
        $photos = $suggestions = [];
        foreach ($measured->outings as $number => $outing) {
            $activity = $outing->activity;
            $count = $counts[$number] ?? 0;
            $photos[$activity->id->asString()] = $count;
            $picked = $measured->trail->answer($activity->id)?->photos;
            if (PickedPhotos::areDue($picked, $count, $measured->photosSeen)) {
                $suggestions[] = [$activity->id, $this->suggest->span($activity->span(), $count)];
            }
        }
        if ($suggestions === []) {
            return new CountedTrail($measured->trail, $measured, $photos);
        }

        $id = $measured->trail->id->asString();
        $trail = $this->find->change($id, static function (Trail $trail) use ($suggestions): Trail {
            foreach ($suggestions as [$activity, $suggested]) {
                $answer = $trail->answer($activity);
                // the owner may have chosen in the meantime
                if ($answer !== null && $answer->photos?->isChosen() !== true) {
                    $trail = $trail->answered($answer->showing($suggested));
                }
            }

            return $trail;
        });

        return $trail instanceof Trail ? new CountedTrail($trail, $measured, $photos) : $trail;
    }
}
