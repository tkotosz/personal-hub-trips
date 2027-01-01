<?php

declare(strict_types=1);

namespace App\Application\SavePlanDay\Data;

final readonly class DayToSave
{
    /**
     * @param int $version the one that was read: another one means that somebody changed the day since
     * @param array<array-key, mixed> $day as it was given
     */
    public function __construct(public string $trip, public int $number, public int $version, public array $day)
    {
    }
}
