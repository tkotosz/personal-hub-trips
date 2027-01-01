<?php

declare(strict_types=1);

namespace App\Application\AllowDaysOff\Component;

use App\Application\AllowDaysOff\Data\DaysToAllow;
use App\Domain\Plan\Given;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlans;

final readonly class KeepThem
{
    public function __construct(private TripPlans $plans)
    {
    }

    public function __invoke(DaysToAllow $command): DaysToAllow|PlanMistakes
    {
        $read = Given::from(
            ['year' => $command->year, 'days' => $command->days],
            static fn (Given $given): DaysToAllow => new DaysToAllow(
                $given->numberOf('year', 2000, 2100),
                $given->numberOf('days', 0, 366),
            ),
        );
        if ($read instanceof DaysToAllow) {
            $this->plans->allowDaysOff($read->year, $read->days);
        }

        return $read;
    }
}
