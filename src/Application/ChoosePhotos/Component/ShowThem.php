<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos\Component;

use App\Application\ChoosePhotos\Data\CheckedPhotos;
use App\Application\FindTrip;
use App\Domain\NoSuchTrip;
use App\Domain\Photos;
use App\Domain\Trip;

/** The large pictures are asked for first: when that fails nothing is chosen, and the owner tries again. */
final readonly class ShowThem
{
    public function __construct(private FindTrip $find, private Photos $photos)
    {
    }

    public function __invoke(CheckedPhotos $checked): Trip|NoSuchTrip
    {
        if ($checked->areNew && $checked->photos->photos !== []) {
            $this->photos->wantLarge($checked->photos->photos);
        }

        return $this->find->change(
            $checked->trip->id->asString(),
            static fn (Trip $trip): Trip => $trip->withDay($trip->day($checked->day)->showing($checked->photos)),
        );
    }
}
