<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\DrawnLap;
use App\Domain\FoundLap;
use App\Domain\LapSums;
use App\Tests\Support\InventedLake;
use PHPUnit\Framework\TestCase;

/** What is said of parts of longer rides. The rest of the sums is in `DrawnLakeTest`. */
final class LapSumsTest extends TestCase
{
    public function testTheRideIsSaidOnlyWhenEveryLapWasAPartOfOne(): void
    {
        $one = self::lap(isPart: true);
        $whole = self::lap(isPart: false);

        self::assertSame(12_000.0, LapSums::of([$one, $one])->rideMeters);
        self::assertNull(LapSums::of([$one, $whole])->rideMeters);
        self::assertSame([2, 12_000.0], [LapSums::of([$one, $one])->count, LapSums::of([$one, $one])->distanceMeters]);
        self::assertFalse($one->mayBeFastest());
        self::assertTrue($whole->mayBeFastest());
    }

    private static function lap(bool $isPart): DrawnLap
    {
        return new DrawnLap(
            InventedLake::lap('r1'),
            new FoundLap([InventedLake::ride('r1', '2026-05-01T09:00:00Z')], $isPart, 6_000.0, 1200, 25.0, ['way']),
            [Day::fromTrusted('2026-05-01')],
            false,
        );
    }
}
