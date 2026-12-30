<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\FindTrip;
use App\Application\ShowTrip\Data\CountedTrip;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\NoSuchTrip;
use App\Domain\Photos;
use App\Domain\PhotoSuggestion;
use App\Domain\PickedPhotos;
use App\Domain\Trip;

/**
 * Suggests photos for the days the owner chose none for: when the trip is new, and when photos came after it. This is
 * done when the trip is looked at, as nobody tells this service that new photos came. What is suggested is kept, so
 * it happens once.
 */
final readonly class SuggestPhotos
{
    public function __construct(private Photos $photos, private FindTrip $find)
    {
    }

    public function __invoke(CountedTrip $counted): CountedTrip|NoSuchTrip
    {
        $suggestions = [];
        foreach ($counted->trip->period->days as $day) {
            if ($counted->trip->day($day)->wantsSuggestion($counted->photosOn($day))) {
                $suggestions[] = [$day, $this->suggestionFor($day, $counted)];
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

        return $trip instanceof Trip ? new CountedTrip($trip, $counted->photos, $counted->share) : $trip;
    }

    private function suggestionFor(Day $day, CountedTrip $counted): PickedPhotos
    {
        $ids = $this->suggested($day, $counted);
        if ($ids !== []) {
            $this->photos->wantLarge($ids);
        }

        return PickedPhotos::suggested($ids, $counted->photosOn($day));
    }

    /** @return list<HubId> */
    private function suggested(Day $day, CountedTrip $counted): array
    {
        return $counted->photosOn($day) === 0
            ? []
            : PhotoSuggestion::from($this->photos->in($day->in($counted->trip->zone)));
    }
}
