<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos\Component;

use App\Application\CheckChoice;
use App\Application\ChoosePhotos\Data\CheckedPhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Application\FindDay;
use App\Application\FindTrip;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;

/** Each is a photo of that day. Some can be taken away without asking the service photos, also while it is down. */
final readonly class CheckPhotos
{
    public function __construct(private FindTrip $find, private CheckChoice $check)
    {
    }

    public function __invoke(PhotosToShow $command): CheckedPhotos|InvalidValue|NoSuchTrip
    {
        $trip = $this->find->by($command->trip);
        if ($trip instanceof NoSuchTrip) {
            return $trip;
        }
        $day = FindDay::of($trip, $command->day);
        if ($day instanceof InvalidValue) {
            return $day;
        }
        $fewer = $trip->day($day)->photos?->fewer($command->photoIds);
        if ($fewer !== null) {
            return new CheckedPhotos($trip, $day, $fewer, areNew: false);
        }
        $picked = $this->check->of(
            $command->photoIds,
            $day->in($trip->zone),
            new InvalidValue('photoIds', 'NOT_OF_DAY', 'One of them is no photo of this day.'),
        );

        return $picked instanceof InvalidValue ? $picked : new CheckedPhotos($trip, $day, $picked);
    }
}
