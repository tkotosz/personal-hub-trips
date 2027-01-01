<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\FindTrip;
use App\Application\PhotosFor;
use App\Application\ShowTrip\Data\AskedTrip;
use App\Domain\Day;
use App\Domain\NoSuchTrip;
use App\Domain\Photos;
use App\Domain\Trip;

/**
 * Suggests photos for the days the owner chose none for: when the trip is new, and when photos came after it. This is
 * done when the trip is looked at, as nobody tells this service that new photos came. What is suggested is kept, so
 * it happens once. What the owner looks at while they put the trip on their site stays: that is what they choose.
 */
final readonly class SuggestPhotos
{
    public function __construct(private Photos $photos, private PhotosFor $suggest, private FindTrip $find)
    {
    }

    public function __invoke(AskedTrip $asked): AskedTrip|NoSuchTrip
    {
        $due = [];
        foreach ($asked->trip->period->days as $day) {
            if ($asked->trip->day($day)->wantsSuggestion($asked->photosOn($day), $asked->photosSeen)) {
                $due[$day->asString()] = [$day->in($asked->trip->zone), $asked->photosOn($day)];
            }
        }
        if ($due === []) {
            return $asked;
        }
        $suggestions = $this->suggest->spans($due);

        $id = $asked->trip->id->asString();
        $trip = $this->find->change($id, static function (Trip $trip) use ($suggestions): Trip {
            foreach ($suggestions as $day => $photos) {
                $day = Day::fromTrusted($day);
                // the owner may have chosen in the meantime
                if ($trip->day($day)->photos?->isChosen() !== true) {
                    $trip = $trip->withDay($trip->day($day)->showing($photos));
                }
            }

            return $trip;
        });

        return $trip instanceof Trip
            ? $asked->showing($trip, $this->photos->of($trip->photos()))
            : $trip;
    }
}
