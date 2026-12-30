<?php

declare(strict_types=1);

namespace App\Domain;

/** A town an activity went through. */
final readonly class TownReached
{
    public function __construct(
        public string $id,
        public string $name,
        /** ISO code. */
        public string $country,
        /** Whether the owner was never there before. */
        public bool $isFirst,
    ) {
    }
}
