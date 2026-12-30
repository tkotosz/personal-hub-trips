<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos\Component;

use App\Application\ChoosePhotos\Data\CheckedPhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Application\FindDay;
use App\Application\FindTrip;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\PickedPhotos;

/** Each is a photo of that day. They are kept in the order they were taken. */
final readonly class CheckPhotos
{
    public function __construct(private FindTrip $find, private Photos $photos)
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
        $ids = [];
        foreach ($command->photoIds as $id) {
            $id = HubId::from($id, 'photoIds');
            if ($id instanceof InvalidValue) {
                return $id;
            }
            $ids[] = $id;
        }
        $picked = PickedPhotos::chosen($ids);
        if ($picked instanceof InvalidValue) {
            return $picked;
        }
        $photos = $picked->photos === [] ? [] : $this->photos->of($picked->photos);
        $span = $day->in($trip->zone);
        foreach ($picked->photos as $id) {
            $photo = $photos[$id->asString()] ?? null;
            if ($photo === null || !$span->holds($photo->takenAt)) {
                return new InvalidValue('photoIds', 'NOT_OF_DAY', 'One of them is no photo of this day.');
            }
        }
        usort($photos, static fn (Photo $a, Photo $b): int
            => [$a->takenAt, $a->id->asString()] <=> [$b->takenAt, $b->id->asString()]);
        $sorted = PickedPhotos::chosen(array_map(static fn (Photo $photo): HubId => $photo->id, $photos));

        return $sorted instanceof InvalidValue ? $sorted : new CheckedPhotos($trip, $day, $sorted);
    }
}
