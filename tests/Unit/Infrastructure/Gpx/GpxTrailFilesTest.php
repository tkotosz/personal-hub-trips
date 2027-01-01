<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Gpx;

use App\Domain\DrawnWater;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\TrailLine;
use App\Infrastructure\Gpx\GpxTrailFiles;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\InventedLap;
use App\Tests\Support\InventedTrail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What else GPX files have, and where names stand in them. */
final class GpxTrailFilesTest extends TestCase
{
    public function testEveryTrackIsAStageWithAllOfItsParts(): void
    {
        $line = self::read(<<<'GPX'
            <?xml version="1.0" encoding="UTF-8"?>
            <g:gpx xmlns:g="http://www.topografix.com/GPX/1/0" version="1.0">
              <g:metadata><g:name>All of it</g:name></g:metadata>
              <g:wpt lat="10.01" lon="20"><g:ele>5</g:ele><g:name>Mill &amp; Hut</g:name><g:sym>Flag</g:sym></g:wpt>
              <g:rte><g:name>A plan</g:name><g:rtept lat="50" lon="50"><g:name>Far</g:name></g:rtept></g:rte>
              <g:trk>
                <g:name>Gate, Mill</g:name><g:extensions><g:name>Not this</g:name></g:extensions><g:number>4</g:number>
                <g:trkseg>
                  <g:trkpt lat="10" lon="20"><g:ele>1.5</g:ele><g:time>2026-05-01T09:00:00Z</g:time></g:trkpt>
                  <g:trkpt lat="10.005" lon="20"><g:name>Nor this</g:name><g:ele>2</g:ele></g:trkpt>
                </g:trkseg>
                <g:trkseg/>
                <g:trkseg><g:trkpt lat="10.01" lon="20"><g:ele>-3</g:ele></g:trkpt></g:trkseg>
              </g:trk>
              <g:trk><g:number>5</g:number><g:trkseg>
                <g:trkpt lat="10.01" lon="20"><g:ele>-3</g:ele></g:trkpt>
                <g:trkpt lat="10.02" lon="20"><g:ele>7</g:ele></g:trkpt>
              </g:trkseg><g:name>Mill, Lake</g:name></g:trk>
            </g:gpx>
            GPX);

        self::assertInstanceOf(TrailLine::class, $line);
        self::assertSame(
            [[4, 'Gate, Mill', -3], [5, 'Mill, Lake', 7]],
            array_map(static fn ($stage): array => [
                $stage->number,
                $stage->name->asString(),
                $stage->points[count($stage->points) - 1][2],
            ], $line->stages),
        );
        self::assertCount(1, $line->stamps);
        self::assertSame('Mill & Hut', $line->stamps[0]->name->asString());
        self::assertEqualsWithDelta(1112.0, $line->metersTo($line->stamps[0]->point), 1.0);
    }

    public function testNothingIsLoadedFromElsewhere(): void
    {
        $line = self::read(<<<'GPX'
            <?xml version="1.0"?>
            <!DOCTYPE gpx [<!ENTITY secret SYSTEM "file:///etc/hostname">]>
            <gpx><trk><name>Gate &secret;</name><trkseg>
              <trkpt lat="10" lon="20"><ele>1</ele></trkpt><trkpt lat="10.01" lon="20"><ele>1</ele></trkpt>
            </trkseg></trk></gpx>
            GPX);

        self::assertSame('Gate', $line instanceof TrailLine ? $line->stages[0]->name->asString() : 'Gate');
    }

    public function testAPlaceThatIsNone(): void
    {
        $line = self::read('<gpx><trk><name>Gate</name><trkseg><trkpt lat="north" lon="20"><ele>1</ele></trkpt>'
            . '<trkpt lat="10" lon="20"><ele>1</ele></trkpt></trkseg></trk></gpx>');

        self::assertInstanceOf(InvalidValue::class, $line);
        self::assertSame(['fileId', 'NO_LINE'], [$line->field, $line->code]);
    }

    public function testWhatIsWrittenLoosely(): void
    {
        $line = self::read('<gpx><wpt lat="10" lon="20"><ele>3</ele></wpt><wpt lat="10" lon="20"/><trk>'
            . "<name>Gate</name><number>\n 7 \n</number><trkseg>"
            . '<trkpt lat="10" lon="20"><ele> 1 </ele></trkpt><trkpt lat="10.01" lon="20"><ele>1</ele></trkpt>'
            . '</trkseg></trk></gpx>');

        self::assertInstanceOf(TrailLine::class, $line);
        self::assertSame(7, $line->stages[0]->number);
        self::assertSame([], $line->stamps, 'a waypoint without a name is no stamping point');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function whatCantBe(): iterable
    {
        yield 'a number out of all bounds' => ['99999999999999999999999', '1', 'NOT_IN_ORDER'];
        yield 'a height out of this world' => ['1', '1e12', 'NO_HEIGHTS'];
    }

    #[DataProvider('whatCantBe')]
    public function testNumbersThatCantBe(string $number, string $height, string $code): void
    {
        $line = self::read("<gpx><trk><name>Gate</name><number>$number</number><trkseg>"
            . "<trkpt lat=\"10\" lon=\"20\"><ele>$height</ele></trkpt>"
            . '<trkpt lat="10.01" lon="20"><ele>1</ele></trkpt></trkseg></trk></gpx>');

        self::assertInstanceOf(InvalidValue::class, $line);
        self::assertSame($code, $line->code);
    }

    public function testAFileOfAnotherService(): void
    {
        $files = new InMemoryFiles();
        $files->notForUs = ['f1'];

        $line = new GpxTrailFiles($files)->line(HubId::fromTrusted('f1'));

        self::assertInstanceOf(InvalidValue::class, $line);
        self::assertSame(['fileId', 'NOT_READABLE'], [$line->field, $line->code]);
    }

    public function testTheWaterOfALakeAndTheWayAroundIt(): void
    {
        $corners = [[10.0, 20.0], [10.0, 20.1], [10.1, 20.1], [10.1, 20.0]];
        $island = [[10.05, 20.05], [10.05, 20.06], [10.06, 20.05], [10.05, 20.05]];
        $drawn = self::lake(InventedLap::file(
            // a bay of 11 meters along its shore
            InventedLap::track(' shore ', [$corners[0], [10.0001, 20.05], ...array_slice($corners, 1), $corners[0]]),
            InventedLap::track('way', [[9.99, 20.0], [9.99, 20.11]]),
            InventedLap::track('shore', $island),
            InventedLap::track('Ferry', [[95.0, 20.0]]),
            InventedLap::track('way', []),
        ));

        self::assertInstanceOf(DrawnWater::class, $drawn);
        $square = EncodedLine::of([...$corners, $corners[0]]);
        self::assertSame([$square, EncodedLine::of($island)], $drawn->outline(200_000), 'to 30 meters');
        self::assertCount(6, EncodedLine::read($drawn->outline(11_000)[0]), 'to 5 meters');
        self::assertSame([EncodedLine::of([[9.99, 20.0], [9.99, 20.11]])], $drawn->way(200_000));
    }

    /** @return iterable<string, array{string, string}> */
    public static function whatIsNoLake(): iterable
    {
        $line = [[10.0, 20.0], [10.0, 20.1], [10.1, 20.1]];
        yield 'no GPX' => ['Dear diary', 'NO_GPX'];
        yield 'a trail' => [InventedTrail::gpx([['1', 'Gate, Mill', 10.0]]), 'NO_SHORE'];
        yield 'a shore without points' => [InventedLap::file(InventedLap::track('shore', [])), 'NO_SHORE'];
        yield 'a shore with an end' => [
            InventedLap::file(InventedLap::track('shore', [...$line, [10.1, 20.0]])),
            'NOT_CLOSED',
        ];
        yield 'a way off the earth' => [InventedLap::file(
            InventedLap::track('shore', [...$line, $line[0]]),
            InventedLap::track('way', [[95.0, 20.0], [96.0, 20.0]]),
        ), 'INVALID'];
    }

    #[DataProvider('whatIsNoLake')]
    public function testWhatIsNoLake(string $gpx, string $code): void
    {
        $drawn = self::lake($gpx);

        self::assertInstanceOf(InvalidValue::class, $drawn);
        self::assertSame(['fileId', $code], [$drawn->field, $drawn->code]);
    }

    private static function lake(string $gpx): DrawnWater|InvalidValue
    {
        $files = new InMemoryFiles();
        $files->files['f1'] = $gpx;

        return new GpxTrailFiles($files)->lake(HubId::fromTrusted('f1'));
    }

    private static function read(string $gpx): TrailLine|InvalidValue
    {
        $files = new InMemoryFiles();
        $files->files['f1'] = $gpx;

        return new GpxTrailFiles($files)->line(HubId::fromTrusted('f1'));
    }
}
