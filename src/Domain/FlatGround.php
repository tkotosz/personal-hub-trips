<?php

declare(strict_types=1);

namespace App\Domain;

/** The ground around a place taken as flat: exact enough for a few kilometers, and quick for many points. */
final readonly class FlatGround
{
    private const float METERS_PER_DEGREE = 111_195.0;

    private function __construct(private float $metersEast)
    {
    }

    public static function at(float $latitude): self
    {
        // at a pole a degree to the east is no way at all
        return new self(self::METERS_PER_DEGREE * max(0.001, cos(deg2rad($latitude))));
    }

    /** Of a way so many degrees to the north and to the east. */
    public function squaredMeters(float $north, float $east): float
    {
        return ($north * self::METERS_PER_DEGREE) ** 2 + ($east * $this->metersEast) ** 2;
    }

    /** @return array{float, float} to the north and to the east, of a way so many degrees */
    public function meters(float $north, float $east): array
    {
        return [$north * self::METERS_PER_DEGREE, $east * $this->metersEast];
    }

    public static function degreesNorth(float $meters): float
    {
        return $meters / self::METERS_PER_DEGREE;
    }

    public function degreesEast(float $meters): float
    {
        return $meters / $this->metersEast;
    }
}
