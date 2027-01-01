<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlans\Data;

use App\Domain\Plan\PublicPlan;

final readonly class PublicPlans
{
    /** @param list<PublicPlan> $plans the next one first */
    public function __construct(public array $plans)
    {
    }
}
