<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Plan;

use App\Domain\EncodedLine;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Infrastructure\Gpx\GpxTrailFiles;
use App\Infrastructure\InMemory\InMemoryFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is accepted can be read again from the store, and what is kept there by another release, too. */
final class GivenTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, list<string>}> a text, as it is read, and what is wrong in it */
    public static function texts(): iterable
    {
        yield 'spaces around it' => ["  By the\n lake ", 'By the lake', []];
        yield 'only a hard space' => ["\u{A0}", null, []];
        yield 'only a wide one' => ["\u{3000} ", null, []];
        yield 'hard spaces around it' => ["\u{A0}By the\u{A0}lake\u{2003}", 'By the lake', []];
        yield 'a character that is none' => ["By\0the lake", "By\0the lake", ['INVALID']];
        yield 'another one' => ["By\x1Bthe lake", "By\x1Bthe lake", ['INVALID']];
    }

    /** @param list<string> $codes */
    #[DataProvider('texts')]
    public function testALine(string $text, ?string $line, array $codes): void
    {
        $read = null;
        $mistakes = Given::from(['name' => $text], static function (Given $given) use (&$read): Given {
            $read = $given->line('name');

            return $given;
        });

        self::assertSame($line, $read);
        self::assertSame($codes, $mistakes instanceof PlanMistakes
            ? array_map(static fn (PlanMistake $mistake): string => $mistake->code, $mistakes->all)
            : []);
    }

    public function testTwoNamesThatOnlyDifferInAHardSpaceAreTheSame(): void
    {
        $day = ['kind' => 'RIDE', 'sights' => [['name' => 'Mill'], ['name' => "Mill\u{A0}"]]];
        $names = [];

        Given::from($day, static function (Given $given) use (&$names): Given {
            $names = $given->each('sights', static fn (Given $sight): string => $sight->lineOf('name'));
            $given->choice('kind', ['RIDE']);

            return $given;
        });

        self::assertSame(['Mill', 'Mill'], $names);
    }

    public function testADayThatWasKeptBeforeItHadWarningsDrivesAndLinks(): void
    {
        $day = PlanDay::fromStore(1, 2, [
            'kind' => 'HIKE',
            'notes' => [['what' => 'Water', 'note' => null]],
            'open' => ['Which bridge'],
            'sights' => [['name' => 'The mill', 'latitude' => 10.5, 'longitude' => 20.5, 'picture' => 'a-mill']],
        ])->fields;

        self::assertSame([[], [], []], [$day['warnings'], $day['drives'], $day['links']]);
        self::assertSame(['Which bridge'], $day['open']);
        self::assertSame([null], array_column($day['sights'], 'alongMeters'));
        self::assertSame([null], array_column($day['sights'], 'offMeters'));
    }

    public function testADriveThatWasKeptBeforeItSaidWithWhatIsByCar(): void
    {
        $drives = [self::drive(2), self::drive(2, ['by' => 'FERRY'])];
        $day = PlanDay::fromStore(1, 2, ['kind' => 'TRAVEL', 'drives' => $drives])->fields;

        self::assertSame(['CAR', 'FERRY'], array_column($day['drives'], 'by'));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> a drive, and where it is too much */
    public static function longDrives(): iterable
    {
        $points = static fn (int $count): string => EncodedLine::of(array_fill(0, $count, [10.0, 20.0]));

        yield 'as much as it may be' => [
            self::drive(20, ['minutes' => 4320, 'distanceMeters' => 5_000_000, 'line' => $points(600)]),
            [],
        ];
        yield 'more than that' => [
            self::drive(21, ['minutes' => 4321, 'distanceMeters' => 5_000_001, 'line' => $points(601)]),
            ['drives.0.line', 'drives.0.stops', 'drives.0.minutes', 'drives.0.distanceMeters'],
        ];
    }

    /**
     * @param array<string, mixed> $drive
     * @param list<string> $wrong
     */
    #[DataProvider('longDrives')]
    public function testHowMuchADriveMayBe(array $drive, array $wrong): void
    {
        self::assertSame($wrong, self::mistakesOfDrives([$drive]));
    }

    public function testADayHasAtMostTenDrives(): void
    {
        self::assertSame([], self::mistakesOfDrives(array_fill(0, 10, self::drive(2))));
        self::assertSame(['drives'], self::mistakesOfDrives(array_fill(0, 11, self::drive(2))));
    }

    public function testWhatALaterReleaseKeptIsStillReadAfterGoingBack(): void
    {
        $long = str_repeat('By the lake ', 30) . 'x';
        $many = array_fill(0, 300, 'A lamp');

        $head = PlanHead::fromStore(['summary' => $long, 'pack' => $many, 'moonlight' => ['full' => true]]);
        $day = PlanDay::fromStore(1, 2, [
            'kind' => 'RIDE',
            'route' => ['distanceMeters' => 2_000_000, 'climbMeters' => 200_000, 'surface' => 'sand'],
        ]);

        self::assertSame([$long, $many], [$head->fields['summary'], $head->fields['pack']]);
        self::assertNotNull($day->fields['route']);
        self::assertSame(2_000_000.0, $day->fields['route']['distanceMeters']);
        self::assertSame(200_000, $day->fields['route']['climbMeters']);
    }

    /**
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private static function drive(int $stops, array $more = []): array
    {
        return [
            'name' => 'Home',
            'stops' => array_fill(0, $stops, ['name' => 'Silverton', 'latitude' => 10, 'longitude' => 20]),
            ...$more,
        ];
    }

    /**
     * @param list<array<string, mixed>> $drives
     * @return list<string> where they are
     */
    private static function mistakesOfDrives(array $drives): array
    {
        $files = new InMemoryFiles();
        $read = Given::from(['kind' => 'HIKE', 'drives' => $drives], static fn (Given $given): PlanDay
            => PlanDay::read($given, PlanDay::none(1), new GivenFiles(new GpxTrailFiles($files), $files)));

        return $read instanceof PlanMistakes
            ? array_map(static fn (PlanMistake $mistake): string => implode('.', $mistake->path), $read->all)
            : [];
    }
}
