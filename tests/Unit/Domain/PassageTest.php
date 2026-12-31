<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\DrawnStage;
use App\Domain\Passage;
use App\Domain\StageProgress;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Tests\Support\InventedTrail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Where the hub draws its lines: from when on something counts. */
final class PassageTest extends TestCase
{
    public function testAKilometerIsAskedAbout(): void
    {
        self::assertFalse(new Passage(1.0, [], 999.9, [])->touches());
        self::assertTrue(new Passage(0.1, [], 1000.0, [])->touches());
    }

    public function testHalfOfItsWayMakesItLikely(): void
    {
        self::assertFalse(new Passage(0.49, [], 5000.0, [])->isMostlyOnIt());
        self::assertTrue(new Passage(0.5, [], 5000.0, [])->isMostlyOnIt());
        self::assertFalse(new Passage(1.0, [], 999.9, [])->isMostlyOnIt());
    }

    public function testAStageIsDoneFromFourFifthsOn(): void
    {
        // 9.9 km: 100 points
        [$stage] = self::line(9.9)->stages;
        self::assertCount(100, $stage->points);

        self::assertFalse(new StageProgress($stage, range(0, 78))->isDone());
        self::assertTrue(new StageProgress($stage, range(0, 79))->isDone());
    }

    public function testItsPartsHaveNoGaps(): void
    {
        [$stage] = self::line(9.9)->stages;

        self::assertSame([[0, 1], [4, 5], [9, 9]], new StageProgress($stage, [0, 1, 4, 5, 9])->parts());
        self::assertSame([], new StageProgress($stage, [])->parts());
    }

    public function testAShortStageDoneInPassing(): void
    {
        // stages of 101, 5 and 101 points
        $line = self::line(10, 0.4, 10);
        $all = new Passage(1.0, range(0, 206), 20_400.0, []);

        self::assertSame([1, 2, 3], $all->stagesOf($line));
        self::assertSame(range(0, 206), $all->pointsAbout($line));
        self::assertSame([], new Passage(0.0, [], 0.0, [])->stagesOf($line));
        self::assertSame([], new Passage(0.0, [], 0.0, [])->pointsAbout($line));
    }

    public function testOnlyThePointsOfTheStagesItWasAbout(): void
    {
        // all of the first stage, and where the third comes by it again
        $passage = new Passage(1.0, [...range(0, 100), 150, 151, 152], 10_300.0, []);

        self::assertSame([1], $passage->stagesOf(self::line(10, 0.4, 10)));
        self::assertSame(range(0, 100), $passage->pointsAbout(self::line(10, 0.4, 10)));
    }

    /** @return iterable<string, array{TrailKind, string, bool}> */
    public static function sports(): iterable
    {
        foreach (['hiking', 'walking', 'running', 'trail_running'] as $sport) {
            yield "$sport is on foot" => [TrailKind::OnFoot, $sport, true];
            yield "$sport is not by bike" => [TrailKind::ByBike, $sport, false];
        }
        yield 'cycling is by bike' => [TrailKind::ByBike, 'cycling', true];
        foreach (['virtual_ride', 'swimming', 'skiing'] as $sport) {
            yield "$sport is not on foot" => [TrailKind::OnFoot, $sport, false];
            yield "$sport is not by bike" => [TrailKind::ByBike, $sport, false];
        }
    }

    #[DataProvider('sports')]
    public function testTheSportsOfATrail(TrailKind $kind, string $sport, bool $isTaken): void
    {
        self::assertSame($isTaken, $kind->takes($sport));
    }

    private static function line(float ...$kilometers): TrailLine
    {
        $stages = [];
        $start = 0.0;
        foreach (array_values($kilometers) as $i => $km) {
            $stages[] = new DrawnStage($i + 1, 'Stage', [
                [...InventedTrail::at($start), 1.0],
                [...InventedTrail::at($start + $km), 1.0],
            ]);
            $start += $km;
        }
        $line = TrailLine::drawn($stages, []);
        self::assertInstanceOf(TrailLine::class, $line);

        return $line;
    }
}
