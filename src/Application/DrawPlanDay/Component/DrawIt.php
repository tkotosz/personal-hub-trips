<?php

declare(strict_types=1);

namespace App\Application\DrawPlanDay\Component;

use App\Application\DrawPlanDay\Data\DayToDraw;
use App\Application\FindPlan;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

final readonly class DrawIt
{
    public function __construct(private FindPlan $find)
    {
    }

    public function __invoke(DayToDraw $command): Trip|PlanMistakes|NoSuchTrip
    {
        // read before the trip is locked: another service is asked for it
        $id = HubId::from($command->fileId, 'fileId');
        $file = $id instanceof InvalidValue ? $id : $this->find->givenFiles()->drawn($id);

        return $this->find->change(
            $command->trip,
            static function (Trip $trip, TripPlan $plan) use ($command, $file): TripPlan|PlanMistakes {
                if ($file instanceof InvalidValue) {
                    return PlanMistakes::one([$file->field], $file->code, $file->message);
                }
                $day = $plan->day($command->number)->drawn($command->version, $file);

                return FindPlan::noSuchDay($trip, $command->number)
                    ?? ($day === null ? PlanMistakes::noSuchVersion() : $plan->withDay($day));
            },
        );
    }
}
