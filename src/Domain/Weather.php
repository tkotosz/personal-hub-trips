<?php

declare(strict_types=1);

namespace App\Domain;

/** The weather an activity had. */
final readonly class Weather
{
    public function __construct(
        public float $temperatureCelsius,
        public float $lowestCelsius,
        public float $highestCelsius,
        public float $feelsLikeCelsius,
        public Sky $sky,
        public bool $daylight,
        public float $windMetersPerSecond,
        public float $gustsMetersPerSecond,
        /** Where the wind came from: 0 is north, 90 east. */
        public int $windDirectionDegrees,
    ) {
    }
}
