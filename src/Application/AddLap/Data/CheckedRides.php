<?php

declare(strict_types=1);

namespace App\Application\AddLap\Data;

use App\Domain\HubId;

final readonly class CheckedRides
{
    /** @param non-empty-list<HubId> $rides in the order they were ridden */
    public function __construct(public string $lake, public array $rides)
    {
    }
}
