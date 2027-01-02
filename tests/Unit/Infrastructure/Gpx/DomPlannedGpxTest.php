<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Gpx;

use App\Domain\InvalidValue;
use App\Domain\Plan\GpxPlace;
use App\Domain\Plan\PlaceKind;
use App\Infrastructure\Gpx\DomPlannedGpx;
use DOMDocument;
use DOMElement;
use PHPUnit\Framework\TestCase;

use function Safe\file_get_contents;
use function Safe\json_decode;

/**
 * Places in a GPX file, and the file for Garmin. The example in `tests/Support/places` is the one of
 * github.com/tkotosz/gpx, which makes the same file: change both together.
 */
final class DomPlannedGpxTest extends TestCase
{
    private const string EXAMPLE = __DIR__ . '/../../../Support/places/';
    /** Along the equator, where a hundred-thousandth of a degree is 1.11 m. */
    private const string TRACK = '<trk><trkseg><trkpt lat="0" lon="0"/><trkpt lat="0" lon="0.001"/>'
        . '<trkpt lat="0" lon="0.002"/><trkpt lat="0" lon="0.003"/></trkseg></trk>';

    public function testTheSharedExampleComesOutAsWrittenDown(): void
    {
        $gpx = new DomPlannedGpx()->forGarmin(file_get_contents(self::EXAMPLE . 'planned.gpx'));

        self::assertIsString($gpx);
        $expected = json_decode(file_get_contents(self::EXAMPLE . 'for-garmin.json'), true);
        self::assertIsArray($expected);
        self::assertEquals($expected['places'], array_map(static fn (DOMElement $place): array => [
            'lat' => (float) $place->getAttribute('lat'),
            'lon' => (float) $place->getAttribute('lon'),
            'name' => self::textIn($place, 'name'),
            'description' => self::textIn($place, 'desc'),
            'comment' => self::textIn($place, 'cmt'),
            'type' => self::textIn($place, 'type'),
        ], self::all($gpx, 'wpt')));
        self::assertEquals($expected['track'], array_map(static fn (DOMElement $point): array => [
            (float) $point->getAttribute('lat'),
            (float) $point->getAttribute('lon'),
            (float) self::textIn($point, 'ele'),
        ], self::all($gpx, 'trkpt')));
        self::assertStringNotContainsString('place', $gpx);
        self::assertSame($gpx, new DomPlannedGpx()->forGarmin($gpx), 'one made for Garmin stays to the last byte');
    }

    public function testAPlaceIsWrittenAsItIsReadAgain(): void
    {
        $places = [
            new GpxPlace(
                PlaceKind::Camp,
                'Mill & meadow',
                0.001,
                0.001,
                'By the **lake**',
                'Mo-Su',
                'https://a.example/?a=1&b=2',
            ),
            new GpxPlace(PlaceKind::Sight, 'Cave', 0.01, 0.002, turnoff: [
                'latitude' => 0.0,
                'longitude' => 0.0021,
                'meters' => 400.0,
            ]),
            new GpxPlace(PlaceKind::View, 'Peak', 0.02, 0.002, turnoff: [
                'latitude' => 0.0,
                'longitude' => 0.0025,
                'meters' => null,
            ]),
            new GpxPlace(PlaceKind::Water, 'Baths', 1.0, 1.0, isElsewhere: true),
        ];
        $made = new DomPlannedGpx()->with(self::gpx('<wpt lat="1" lon="1"><name>Old</name></wpt>'), array_map(
            static fn (GpxPlace $place): array => ['place' => $place, 'was' => null],
            $places,
        ));

        self::assertIsString($made);
        self::assertEquals($places, new DomPlannedGpx()->places($made));
        self::assertSame(['camping', 'campsite'], [
            self::textIn(self::all($made, 'wpt')[0], 'cmt'),
            self::textIn(self::all($made, 'wpt')[0], 'type'),
        ]);
    }

    public function testWhatIsNotAskedForStays(): void
    {
        $tap = "<wpt lat=\"0.0010\" lon=\"0.001\">\n    <ele>3</ele>\n    <name>Tap</name>\n"
            . "    <sym>Drinking Water</sym>\n  </wpt>";
        $stars = '<x:stars xmlns:x="x">3</x:stars>';
        $gpx = self::gpx("\n  $tap" . '<wpt lat="0" lon="0.002"><name>Inn</name><type>food</type><extensions>'
            . "$stars</extensions></wpt>");
        $places = new DomPlannedGpx()->places($gpx);
        self::assertIsArray($places);
        self::assertSame([PlaceKind::Water, PlaceKind::Food], array_column($places, 'kind'));

        $changed = new DomPlannedGpx()->with($gpx, [
            ['place' => $places[0], 'was' => 0],
            ['place' => new GpxPlace(PlaceKind::Camp, 'Inn', 0.0, 0.002), 'was' => 1],
        ]);

        self::assertIsString($changed);
        self::assertStringContainsString($tap, $changed);
        self::assertStringContainsString("$stars<place:kind>camp</place:kind>", $changed);
    }

    public function testAFileWithoutATrackHasNothingToBeOn(): void
    {
        $gpx = '<gpx><wpt lat="1" lon="1"><name>Mill</name></wpt></gpx>';

        self::assertSame($gpx, new DomPlannedGpx()->forGarmin($gpx));
    }

    public function testBetweenTwoPiecesOfTheTrackIsNoWay(): void
    {
        $gpx = '<gpx><wpt lat="0" lon="0.004"><name>A</name></wpt><trk>'
            . '<trkseg><trkpt lat="0" lon="0"/><trkpt lat="0" lon="0.001"/></trkseg><trkseg/>'
            . '<trkseg><trkpt lat="0" lon="0.01"/><trkpt lat="0" lon="0.011"/></trkseg></trk></gpx>';

        $made = new DomPlannedGpx()->forGarmin($gpx);

        self::assertIsString($made);
        self::assertSame('0.001', self::all($made, 'wpt')[0]->getAttribute('lon'));
        self::assertCount(4, self::all($made, 'trkpt'));
    }

    public function testAtTheStartThereIsRoomOnlyAhead(): void
    {
        $made = new DomPlannedGpx()->forGarmin(self::gpx(
            '<wpt lat="0" lon="0.00001"><name>Mill</name></wpt><wpt lat="0.0001" lon="0"><name>Bridge</name></wpt>',
        ));

        self::assertIsString($made);
        self::assertSame(['0', '0.00027'], array_map(
            static fn (DOMElement $place): string => $place->getAttribute('lon'),
            self::all($made, 'wpt'),
        ));
    }

    public function testWhatIsNoGpx(): void
    {
        foreach (['', 'Dear diary', '<html/>'] as $text) {
            self::assertInstanceOf(InvalidValue::class, new DomPlannedGpx()->places($text));
            self::assertInstanceOf(InvalidValue::class, new DomPlannedGpx()->forGarmin($text));
            self::assertInstanceOf(InvalidValue::class, new DomPlannedGpx()->with($text, []));
        }
    }

    private static function gpx(string $waypoints): string
    {
        return '<gpx xmlns="http://www.topografix.com/GPX/1/1">' . $waypoints . self::TRACK . '</gpx>';
    }

    /** @return list<DOMElement> */
    private static function all(string $gpx, string $name): array
    {
        $document = new DOMDocument();
        $document->loadXML($gpx);

        return array_values(iterator_to_array($document->getElementsByTagName($name)));
    }

    private static function textIn(DOMElement $element, string $name): string
    {
        return $element->getElementsByTagName($name)->item(0)->textContent ?? '';
    }
}
