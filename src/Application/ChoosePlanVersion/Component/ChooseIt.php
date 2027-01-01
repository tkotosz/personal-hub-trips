<?php

declare(strict_types=1);

namespace App\Application\ChoosePlanVersion\Component;

use App\Application\ChoosePlanVersion\Data\VersionToChoose;
use App\Application\FindPlan;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

final readonly class ChooseIt
{
    public function __construct(private FindPlan $find)
    {
    }

    public function __invoke(VersionToChoose $command): Trip|PlanMistakes|NoSuchTrip
    {
        return $this->find->change(
            $command->trip,
            static fn (Trip $trip, TripPlan $plan): TripPlan|PlanMistakes
                => FindPlan::noSuchDay($trip, $command->number)
                    ?? $plan->choosing($command->number, $command->version)
                    ?? PlanMistakes::noSuchVersion(),
        );
    }
}
