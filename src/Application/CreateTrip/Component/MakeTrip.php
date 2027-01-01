<?php

declare(strict_types=1);

namespace App\Application\CreateTrip\Component;

use App\Application\CheckPeriod;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\FindPlan;
use App\Application\ReadPlan;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\Plan\Given;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Words;
use Psr\Clock\ClockInterface;

final readonly class MakeTrip
{
    public function __construct(
        private Trips $trips,
        private FindPlan $find,
        private ReadPlan $read,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(TripToCreate $command): Trip|InvalidValue|PlanMistakes
    {
        $name = Name::from($command->name);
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
        $files = $this->find->givenFiles();
        // one that is only a name and its days is not planned yet
        $head = $command->ideaIds === [] && $command->areDatesSettled ? null : Given::from(
            ['ideaIds' => $command->ideaIds, 'areDatesSettled' => $command->areDatesSettled],
            fn (Given $given): PlanHead
                => $this->read->head($given, PlanHead::none(), count($period->days), $files),
        );
        if ($head instanceof PlanMistakes) {
            return $head;
        }
        $this->trips->add($trip, $head === null ? null : new TripPlan($head));

        return $trip;
    }
}
