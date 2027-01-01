<?php

declare(strict_types=1);

namespace App\Application\ShowPlan\Data;

final readonly class PlanQuery
{
    public function __construct(public string $trip)
    {
    }
}
