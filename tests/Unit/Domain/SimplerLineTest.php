<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\SimplerLine;
use App\Tests\Support\InventedTrail;
use PHPUnit\Framework\TestCase;

final class SimplerLineTest extends TestCase
{
    public function testWhatIsNearTheWayBetweenItsNeighborsIsLeftOut(): void
    {
        $line = [
            InventedTrail::at(0.0),
            InventedTrail::at(1.0, 0.05),
            InventedTrail::at(2.0, 0.07),
            InventedTrail::at(3.0),
        ];

        self::assertSame([$line[0], $line[2], $line[3]], SimplerLine::of($line, 60.0));
        self::assertSame([$line[0], $line[3]], SimplerLine::of($line, 80.0));
        self::assertSame($line, SimplerLine::of($line, 1.0));
    }

    public function testALineThatComesBackToItsStart(): void
    {
        $line = [InventedTrail::at(0.0), InventedTrail::at(5.0), InventedTrail::at(0.0)];

        self::assertSame($line, SimplerLine::of($line, 60.0));
    }

    public function testWhatHasNothingToLeaveOut(): void
    {
        self::assertSame([], SimplerLine::of([], 60.0));
        self::assertSame([[10.0, 20.0]], SimplerLine::of([[10.0, 20.0]], 60.0));
        self::assertSame([[10.0, 20.0], [10.0, 20.0]], SimplerLine::of([[10.0, 20.0], [10.0, 20.0]], 60.0));
    }

    public function testALineWithACornerAtEachPointStaysAsItIs(): void
    {
        $line = array_map(static fn (int $i): array => InventedTrail::at($i * 0.1, $i % 2), range(0, 1000));

        self::assertSame($line, SimplerLine::of($line, 60.0));
    }
}
