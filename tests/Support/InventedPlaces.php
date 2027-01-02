<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** A GPX file of an invented ride that says where its places are, along the line of `InventedTrail`. */
final readonly class InventedPlaces
{
    private const int STEPS_PER_KM = 2;

    /**
     * @param list<float> $turns the kilometers of the trail it goes between: 0, 10, 0 is there and back
     * @param list<array<string, string>> $places each with a `name`, a `kind`, the kilometer of the trail it is `at`
     *     and how many meters `north` of it; and the kilometer one turns `off` at, or `elsewhere`
     */
    public static function gpx(array $turns, array $places): string
    {
        $points = '';
        foreach (array_slice($turns, 1) as $i => $to) {
            $from = $turns[$i];
            $steps = (int) (abs($to - $from) * self::STEPS_PER_KM);
            for ($step = $i === 0 ? 0 : 1; $step <= $steps; $step++) {
                [$latitude, $longitude] = InventedTrail::at($from + ($to - $from) * $step / $steps);
                $points .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>100</ele></trkpt>', $latitude, $longitude);
            }
        }

        return '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1"'
            . ' xmlns:place="https://github.com/tkotosz/gpx/place/1">'
            . implode('', array_map(self::place(...), $places))
            . "<trk><name>A ride</name><trkseg>$points</trkseg></trk></gpx>\n";
    }

    /**
     * Without anything of the format: the kind is the symbol such a program has for it.
     *
     * @param list<float> $turns
     * @param list<array<string, string>> $places each with a `name`, a `kind`, where it is `at` and how far `north`
     */
    public static function ofAnotherProgram(array $turns, array $places): string
    {
        $gpx = self::gpx($turns, $places);

        return str_replace(
            ['<extensions><place:kind>', '</place:kind></extensions>',
                ' xmlns:place="https://github.com/tkotosz/gpx/place/1"'],
            ['<sym>', '</sym>', ''],
            $gpx,
        );
    }

    /** @return array{float, float} */
    public static function at(float $km, float $north = 0.0): array
    {
        [$latitude, $longitude] = InventedTrail::at($km, $north / 1000);

        return [round($latitude, 6), round($longitude, 6)];
    }

    /** @param array<string, string> $place */
    private static function place(array $place): string
    {
        [$latitude, $longitude] = self::at((float) $place['at'], (float) $place['north']);
        $off = $place['off'] ?? '';
        [$offLatitude, $offLongitude] = self::at((float) $off);

        return "<wpt lat=\"$latitude\" lon=\"$longitude\"><name>{$place['name']}</name><extensions>"
            . "<place:kind>{$place['kind']}</place:kind>"
            . ($off === '' ? '' : "<place:turnoff lat=\"$offLatitude\" lon=\"$offLongitude\"/>")
            . (($place['elsewhere'] ?? '') === '' ? '' : '<place:elsewhere/>')
            . '</extensions></wpt>';
    }
}
