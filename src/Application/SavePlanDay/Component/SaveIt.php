<?php

declare(strict_types=1);

namespace App\Application\SavePlanDay\Component;

use App\Application\FindPlan;
use App\Application\SavePlanDay\Data\DayToSave;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

final readonly class SaveIt
{
    public function __construct(private FindPlan $find)
    {
    }

    public function __invoke(DayToSave $command): Trip|PlanMistakes|NoSuchTrip
    {
        return $this->find->changeAsGiven(
            $command->trip,
            static fn (Trip $trip, TripPlan $plan, GivenFiles $files): TripPlan|PlanMistakes
                => FindPlan::noSuchDay($trip, $command->number) ?? self::saved($command, $plan, $files),
        );
    }

    private static function saved(DayToSave $command, TripPlan $plan, GivenFiles $files): TripPlan|PlanMistakes
    {
        $before = $plan->day($command->number);

        return $before->version === $command->version
            ? Given::from($command->day, static fn (Given $given): TripPlan
                => $plan->withDay(PlanDay::read($given, $before, $files)), ['day'])
            : PlanMistakes::one(['version'], 'CHANGED', sprintf(
                'The day was changed since it was read: it is version %d now.',
                $before->version,
            ));
    }
}
