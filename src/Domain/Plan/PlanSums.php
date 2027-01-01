<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\EncodedLine;
use App\Domain\SimplerLine;

/** What a year says of a planned day. Kept beside the day, so a year is read without its days. */
final readonly class PlanSums
{
    /** An outline is for a small map: nowhere farther than this from the way itself. */
    private const float OUTLINE_METERS = 200.0;

    /** @param ?string $outline a simplified line, encoded; null without one */
    public function __construct(
        public bool $isRide,
        public int $meters,
        public int $climbMeters,
        public ?string $outline,
    ) {
    }

    /** @param string $line encoded */
    public static function outline(string $line): ?string
    {
        return $line === '' ? null : EncodedLine::of(SimplerLine::of(EncodedLine::read($line), self::OUTLINE_METERS));
    }
}
