<?php

declare(strict_types=1);

namespace App\Domain;

/** How much of a stage was done. */
final readonly class StageProgress
{
    /** Nobody starts and ends on the meter, and a way around something does not undo a stage. */
    private const float DONE = 0.8;

    /** @param list<int> $points those of the stage someone came by, counted from its start, in their order */
    public function __construct(public TrailStage $stage, public array $points)
    {
    }

    public function isDone(): bool
    {
        return count($this->points) >= self::DONE * count($this->stage->points);
    }

    /** All of a stage that is done, so a trail with all of them done has nothing left. */
    public function doneMeters(): float
    {
        return $this->isDone() ? $this->stage->meters : count($this->points) * $this->stage->metersPerPoint();
    }

    /** @return list<array{int, int}> the first and the last point of each part without a gap */
    public function parts(): array
    {
        $parts = [];
        foreach ($this->points as $point) {
            $last = count($parts) - 1;
            if ($last >= 0 && $parts[$last][1] === $point - 1) {
                $parts[$last][1] = $point;
            } else {
                $parts[] = [$point, $point];
            }
        }

        return $parts;
    }
}
