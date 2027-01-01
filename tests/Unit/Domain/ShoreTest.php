<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\LineBox;
use App\Domain\Shore;
use App\Tests\Support\InventedLake;
use App\Tests\Support\InventedLoop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Most rides are far from a lake: that is seen from where they went to, without comparing their points with it. */
final class ShoreTest extends TestCase
{
    /** @return iterable<string, array{list<list<array{float, float}>>, bool}> what is near is 1.1 km from the water, 0.0099 degrees */
    public static function lines(): iterable
    {
        yield 'no line' => [[], false];
        yield 'a line without a point' => [[[]], false];
        yield 'just near, in the south' => [[[[9.0, 20.01], [9.9903, 20.01]]], true];
        yield 'not near, in the south' => [[[[9.0, 20.01], [9.9899, 20.01]]], false];
        yield 'just near, in the north' => [[[[10.0322, 20.01], [11.0, 20.01]]], true];
        yield 'not near, in the north' => [[[[10.0326, 20.01], [11.0, 20.01]]], false];
        yield 'not near, in the west' => [[[[10.01, 19.0], [10.01, 19.98]]], false];
        yield 'not near, in the east' => [[[[10.01, 20.04], [10.01, 21.0]]], false];
        yield 'near with its second line' => [
            [[[9.0, 20.01], [9.1, 20.01]], [[10.01, 20.01], [10.01, 20.02]]],
            true,
        ];
    }

    /** @param list<list<array{float, float}>> $lines */
    #[DataProvider('lines')]
    public function testWhetherLinesMayBeNear(array $lines, bool $isNear): void
    {
        $shore = Shore::of(InventedLake::with());
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', ...$lines);

        self::assertSame($isNear, $shore->mayBeNear(LineBox::around($ride->route)));
        self::assertSame($isNear, $shore->cut($shore->way($ride)) !== null, 'as its points say');
    }
}
