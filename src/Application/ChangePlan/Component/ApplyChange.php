<?php

declare(strict_types=1);

namespace App\Application\ChangePlan\Component;

use App\Application\ChangePlan\Data\PlanChange;
use App\Application\FindPlan;
use App\Application\ReadPlan;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

final readonly class ApplyChange
{
    public function __construct(private FindPlan $find, private ReadPlan $read)
    {
    }

    public function __invoke(PlanChange $change): Trip|PlanMistakes|NoSuchTrip
    {
        return $this->find->changeAsGiven(
            $change->trip,
            fn (Trip $trip, TripPlan $plan, GivenFiles $files): TripPlan|PlanMistakes => Given::from(
                $change->changed,
                fn (Given $given): TripPlan => $plan->under(
                    $this->read->head($given, $plan->head, count($trip->period->days), $files),
                ),
            ),
        );
    }
}
