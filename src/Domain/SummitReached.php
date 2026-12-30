<?php

declare(strict_types=1);

namespace App\Domain;

/** A peak or a pass an activity reached. */
final readonly class SummitReached
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $isPass,
        public ?int $elevationMeters,
        public Position $position,
        /** Whether the owner had not reached it before. */
        public bool $isFirst,
    ) {
    }
}
