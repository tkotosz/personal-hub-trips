<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\TimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class DayTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> day, zone and since when it is long over */
    public static function days(): iterable
    {
        yield 'in winter' => ['2026-12-10', 'Europe/London', '2026-12-12T00:00:00Z'];
        yield 'in summer' => ['2026-07-10', 'Europe/London', '2026-07-11T23:00:00Z'];
        yield 'far to the east' => ['2026-07-10', 'Pacific/Auckland', '2026-07-11T12:00:00Z'];
        yield 'far to the west' => ['2026-12-10', 'Pacific/Honolulu', '2026-12-12T10:00:00Z'];
        yield 'before a day of 23 hours' => ['2026-03-28', 'Europe/London', '2026-03-30T00:00:00Z'];
        yield 'before a day of 25 hours' => ['2026-10-24', 'Europe/London', '2026-10-25T23:00:00Z'];
    }

    #[DataProvider('days')]
    public function testItIsLongOver24HoursAfterItsEndByTheClocksThere(string $day, string $zone, string $since): void
    {
        $day = Day::fromTrusted($day);
        $zone = TimeZone::fromTrusted($zone);
        $since = new DateTimeImmutable($since);

        self::assertTrue($day->isLongOver($zone, $since));
        self::assertFalse($day->isLongOver($zone, $since->modify('-1 second')));
    }
}
