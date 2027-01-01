<?php

declare(strict_types=1);

namespace App\Application\DrawPlanDay\Data;

final readonly class DayToDraw
{
    /**
     * @param ?int $version whose way it is, counted from 0; null: the day's own
     * @param string $fileId in the hub's files
     */
    public function __construct(
        public string $trip,
        public int $number,
        public ?int $version,
        public string $fileId,
    ) {
    }
}
