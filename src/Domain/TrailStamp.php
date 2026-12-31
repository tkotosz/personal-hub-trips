<?php

declare(strict_types=1);

namespace App\Domain;

/** A place on a trail where a stamp waits for those who walk it. */
final readonly class TrailStamp
{
    /** @param int $point the one of the trail nearest to it, from the trail's start (`TrailLine::points()`) */
    public function __construct(public Name $name, public Position $position, public int $point)
    {
    }
}
