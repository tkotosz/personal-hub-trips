<?php

declare(strict_types=1);

namespace App\Tests\Support;

use function Safe\base64_decode;

/** An invented ride along the line of `InventedTrail`, ten meters up with each kilometer, and a picture on its way. */
final readonly class InventedRide
{
    private const float STEP_KM = 0.5;

    /** As GPX. Where one part ends and the next one begins elsewhere, there is a ferry. */
    public static function gpx(float ...$fromAndTo): string
    {
        $points = '';
        foreach (array_chunk($fromAndTo, 2) as [$from, $to]) {
            for ($km = $from; $km <= $to; $km += self::STEP_KM) {
                [$latitude, $longitude] = InventedTrail::at($km);
                $points .= sprintf(
                    '<trkpt lat="%.6F" lon="%.6F"><ele>%.1F</ele></trkpt>',
                    $latitude,
                    $longitude,
                    100 + 10 * $km,
                );
            }
        }

        return '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1">'
            . "<trk><name>A ride</name><trkseg>$points</trkseg></trk></gpx>\n";
    }

    /** In Base64, as far as it is looked at. */
    public static function picture(string $shown): string
    {
        return base64_encode("RIFF\0\0\0\0WEBPVP8 $shown");
    }

    /** What a picture of it shows. */
    public static function shown(string $picture): string
    {
        return substr(base64_decode($picture, true), 16);
    }
}
