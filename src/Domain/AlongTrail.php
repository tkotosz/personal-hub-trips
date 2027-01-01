<?php

declare(strict_types=1);

namespace App\Domain;

/** Where along a trail something of an outing was. */
final readonly class AlongTrail
{
    /** What is farther away is of the outing, but at no place along the trail. */
    private const float AT_THE_TRAIL_METERS = 1000.0;

    /** @var list<int> where the trail comes by a place twice, it was on the part that was walked then */
    private array $walked;

    public function __construct(private TrailLine $line, private Passage $passage)
    {
        $this->walked = $passage->pointsAbout($line);
    }

    /** The point of the trail nearest to a place, from the trail's start; null when it was away from the trail. */
    public function pointAt(Position $place): ?int
    {
        return $this->line->nearest($place, $this->walked, self::AT_THE_TRAIL_METERS)
            ?? $this->line->nearest($place, $this->passage->points, self::AT_THE_TRAIL_METERS);
    }
}
