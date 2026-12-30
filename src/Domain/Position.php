<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A point on earth, in degrees. */
final readonly class Position
{
    private const float EARTH_METERS = 6_371_000.0;

    private function __construct(public float $latitude, public float $longitude)
    {
    }

    public static function from(float $latitude, float $longitude): self|InvalidValue
    {
        return match (true) {
            !is_finite($latitude) || abs($latitude) > 90.0
                => new InvalidValue('latitude', 'INVALID', 'A latitude is -90 to 90.'),
            !is_finite($longitude) || abs($longitude) > 180.0
                => new InvalidValue('longitude', 'INVALID', 'A longitude is -180 to 180.'),
            default => new self($latitude, $longitude),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(float $latitude, float $longitude): self
    {
        $valid = self::from($latitude, $longitude);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored position is not one');
    }

    public function equals(self $other): bool
    {
        return $this->latitude === $other->latitude && $this->longitude === $other->longitude;
    }

    public function metersTo(self $other): float
    {
        $north = sin(deg2rad($other->latitude - $this->latitude) / 2) ** 2;
        $east = sin(deg2rad($other->longitude - $this->longitude) / 2) ** 2;
        $part = $north + cos(deg2rad($this->latitude)) * cos(deg2rad($other->latitude)) * $east;

        return 2 * self::EARTH_METERS * asin(min(1.0, sqrt($part)));
    }
}
