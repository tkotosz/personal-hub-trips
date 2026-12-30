<?php

declare(strict_types=1);

namespace App\Application\RemoveTrip\Component;

use App\Application\FindTrip;
use App\Application\RemoveTrip\Data\RemovedTrip;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Domain\NoSuchTrip;
use App\Domain\Trips;

final readonly class ForgetTrip
{
    public function __construct(private FindTrip $find, private Trips $trips)
    {
    }

    public function __invoke(TripToRemove $command): RemovedTrip|NoSuchTrip
    {
        $trip = $this->find->by($command->id);
        if ($trip instanceof NoSuchTrip) {
            return $trip;
        }
        $this->trips->remove($trip->id);

        return new RemovedTrip($trip->id);
    }
}
