<?php

declare(strict_types=1);

namespace App\Application\TickTodo\Component;

use App\Application\FindPlan;
use App\Application\TickTodo\Data\TodoToTick;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

final readonly class TickIt
{
    public function __construct(private FindPlan $find)
    {
    }

    public function __invoke(TodoToTick $command): Trip|PlanMistakes|NoSuchTrip
    {
        return $this->find->change(
            $command->trip,
            static function (Trip $trip, TripPlan $plan) use ($command): TripPlan|PlanMistakes {
                $head = $plan->head->ticked($command->todo, $command->isDone);

                return $head === null
                    ? PlanMistakes::one(['todoId'], 'NOT_FOUND', 'The trip has no such to-do.')
                    : $plan->under($head);
            },
        );
    }
}
