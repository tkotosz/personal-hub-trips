<?php

declare(strict_types=1);

namespace App\Application\TickTodo;

use App\Application\TickTodo\Component\TickIt;
use App\Application\TickTodo\Data\TodoToTick;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a to-do of a trip is done, or is not after all. */
final readonly class TickTodo
{
    /** @return Pipeline<TodoToTick, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TodoToTick::class, 'Tick to-do')
            ->pipe(TickIt::class);
    }
}
