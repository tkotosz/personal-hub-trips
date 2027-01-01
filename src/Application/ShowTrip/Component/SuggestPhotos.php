<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\FindTrip;
use App\Application\PhotosFor;
use App\Application\ShowTrip\Data\CountedTrip;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;

/**
 * Suggests photos for the days the owner chose none for: when the trip is new, and when photos came after it. This is
 * done when the trip is looked at, as nobody tells this service that new photos came. What is suggested is kept, so
 * it happens once. What the owner looks at while they put the trip on their site stays: that is what they choose.
 */
final readonly class SuggestPhotos
{
    public function __construct(private PhotosFor $photos, private FindTrip $find)
    {
    }

    public function __invoke(CountedTrip $counted): CountedTrip|NoSuchTrip
    {
        $suggestions = [];
        foreach ($counted->trip->period->days as $day) {
            if ($counted->trip->day($day)->wantsSuggestion($counted->photosOn($day), $counted->photosSeen)) {
                $suggestions[] = [
                    $day,
                    $this->photos->span($day->in($counted->trip->zone), $counted->photosOn($day)),
                ];
            }
        }
        if ($suggestions === []) {
            return $counted;
        }

        $id = $counted->trip->id->asString();
        $trip = $this->find->change($id, static function (Trip $trip) use ($suggestions): Trip {
            foreach ($suggestions as [$day, $photos]) {
                // the owner may have chosen in the meantime
                if ($trip->day($day)->photos?->isChosen() !== true) {
                    $trip = $trip->withDay($trip->day($day)->showing($photos));
                }
            }

            return $trip;
        });

        return $trip instanceof Trip
            ? new CountedTrip($trip, $counted->photos, $counted->share, $counted->site)
            : $trip;
    }
}
