<?php

declare(strict_types=1);

namespace App\Application\CreateTrip\Component;

use App\Application\CheckPeriod;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Domain\InvalidValue;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\TripName;
use App\Domain\Trips;
use App\Domain\Words;
use Psr\Clock\ClockInterface;

final readonly class MakeTrip
{
    public function __construct(private Trips $trips, private ClockInterface $clock)
    {
    }

    public function __invoke(TripToCreate $command): Trip|InvalidValue
    {
        $name = TripName::from($command->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $period = CheckPeriod::between($command->from, $command->to);
        if ($period instanceof InvalidValue) {
            return $period;
        }
        $zone = TimeZone::from($command->timeZone);
        if ($zone instanceof InvalidValue) {
            return $zone;
        }
        $trip = new Trip($this->trips->nextId(), $name, $period, $zone, Words::none(), $this->clock->now());
        $this->trips->add($trip);

        return $trip;
    }
}
