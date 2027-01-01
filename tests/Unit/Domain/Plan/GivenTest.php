<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Plan;

use App\Domain\Plan\Given;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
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
}
