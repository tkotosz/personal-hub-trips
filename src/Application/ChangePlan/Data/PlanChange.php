<?php

declare(strict_types=1);

namespace App\Application\ChangePlan\Data;

final readonly class PlanChange
{
    /** @param array<array-key, mixed> $changed as it was given: what is left out stays, null takes away */
    public function __construct(public string $trip, public array $changed)
    {
    }
}
