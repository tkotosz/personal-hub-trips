<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A moment of a recording. */
final readonly class TrackPoint
{
    public function __construct(
        public DateTimeImmutable $time,
        public ?Position $position,
        public ?float $elevationMeters,
    ) {
    }
}
