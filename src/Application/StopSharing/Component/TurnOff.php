<?php

declare(strict_types=1);

namespace App\Application\StopSharing\Component;

use App\Application\FindTrip;
use App\Application\StopSharing\Data\TripToHide;
use App\Domain\NoSuchTrip;
use App\Domain\Shares;
use App\Domain\Trip;

final readonly class TurnOff
{
    public function __construct(private FindTrip $find, private Shares $shares)
    {
    }

    public function __invoke(TripToHide $command): Trip|NoSuchTrip
    {
        $trip = $this->find->by($command->tripId);
        if ($trip instanceof Trip) {
            $this->shares->end($trip->id);
        }

        return $trip;
    }
}
