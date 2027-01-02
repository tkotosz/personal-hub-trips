<?php

declare(strict_types=1);

namespace App\Application\ChangePlanPlaces\Data;

use App\Domain\Plan\WayOfDay;

final readonly class PlacesToChange
{
    /**
     * @param int $version the one of the day that was read
     * @param array<array-key, mixed> $changes `add`, `change` and `remove`, as the schema has them
     */
    public function __construct(
        public string $trip,
        public int $number,
        public int $version,
        public WayOfDay $way,
        public array $changes,
    ) {
    }
}
