<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** An invented trail: straight to the east from 10 north, 20 east, as GPX. */
final readonly class InventedTrail
{
    /** @return array{float, float} latitude and longitude so many kilometers along it, and north of it */
    public static function at(float $km, float $north = 0.0): array
    {
        return [
            10.0 + $north * 1000 / 111_195,
            20.0 + $km * 1000 / (111_195 * cos(deg2rad(10.0))),
        ];
    }

    /**
     * @param list<array{string, string, float}> $stages number (or nothing), name and kilometers of each
     * @param list<array{string, float, float}> $stamps name, kilometers along the trail and north of it
     */
    public static function gpx(array $stages, array $stamps = []): string
    {
        $gpx = '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1">';
        foreach ($stamps as [$name, $km, $north]) {
            [$latitude, $longitude] = self::at($km, $north);
            $gpx .= sprintf('<wpt lat="%.6F" lon="%.6F"><name>%s</name></wpt>', $latitude, $longitude, $name);
        }
        $start = 0.0;
        foreach ($stages as [$number, $name, $km]) {
            $points = '';
            foreach ([0.0, 0.3, 1.0] as $share) {
                [$latitude, $longitude] = self::at($start + $share * $km);
                $points .= sprintf(
                    '<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>',
                    $latitude,
                    $longitude,
                    $share === 0.3 ? 400 : 100,
                );
            }
            $gpx .= "<trk><name>$name</name>" . ($number === '' ? '' : "<number>$number</number>")
                . "<trkseg>$points</trkseg></trk>";
            $start += $km;
        }

        return "$gpx</gpx>";
    }
}
