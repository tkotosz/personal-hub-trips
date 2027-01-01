<?php

declare(strict_types=1);

namespace App\Application\ChooseMainPhoto\Component;

use App\Application\ChooseMainPhoto\Data\MainPhoto;
use App\Application\FindDay;
use App\Application\FindTrip;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;

/** As with the cover, photos the hub suggested stay a suggestion. */
final readonly class MakeItMain
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(MainPhoto $command): Trip|InvalidValue|NoSuchTrip
    {
        $photo = $command->photoId === null ? null : HubId::from($command->photoId, 'photoId');
        if ($photo instanceof InvalidValue) {
            return $photo;
        }

        return $this->find->change($command->trip, static function (Trip $trip) use ($command, $photo) {
            $day = FindDay::of($trip, $command->day);
            if ($day instanceof InvalidValue) {
                return $day;
            }
            $decided = $trip->day($day);

            return $photo === null || $photo->isIn($decided->photos->photos ?? [])
                ? $trip->withDay($decided->withMainPhoto($photo))
                : new InvalidValue('photoId', 'NOT_OF_DAY', 'This photo is not among those shown of this day.');
        });
    }
}
