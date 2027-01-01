<?php

declare(strict_types=1);

namespace App\Application\AddLap\Data;

final readonly class LapToAdd
{
    /** @param list<string> $activityIds of its rides */
    public function __construct(public string $lake, public array $activityIds)
    {
    }
}
