<?php

declare(strict_types=1);

namespace App\Application\CreateTrip\Data;

final readonly class TripToCreate
{
    /** @param list<string> $ideaIds the ideas it comes from, in the service explore */
    public function __construct(
        public string $name,
        public string $from,
        public string $to,
        public string $timeZone,
        public array $ideaIds = [],
        /** False while the dates are only a possibility. */
        public bool $areDatesSettled = true,
    ) {
    }
}
