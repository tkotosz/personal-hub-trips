<?php

declare(strict_types=1);

namespace App\Domain;

/** What an activity had to do with a trail. */
final readonly class Passage
{
    /** What is shorter is a crossing, or a walk around a village the trail goes through. */
    private const float TOUCHES_METERS = 1000.0;
    private const float MOSTLY = 0.5;

    /**
     * @param float $share how much of its own way was on the trail, 0 to 1
     * @param list<int> $points those of the trail it came by, from the trail's start (`TrailLine::points()`)
     * @param float $meters of the trail: what these points stand for
     * @param list<int> $stamps those it came by, as `TrailLine::$stamps` counts them from 0
     */
    public function __construct(
        public float $share,
        public array $points,
        public float $meters,
        public array $stamps,
    ) {
    }

    /** Whether it may have been about the trail: only the owner knows. */
    public function touches(): bool
    {
        return $this->meters >= self::TOUCHES_METERS;
    }

    /** Whether it most likely was about the trail. */
    public function isMostlyOnIt(): bool
    {
        return $this->touches() && $this->share >= self::MOSTLY;
    }

    /** @return list<int> the numbers of the stages it was on: a kilometer or more of each, or else only the most */
    public function stagesOf(TrailLine $line): array
    {
        $meters = [];
        $first = 0;
        foreach ($line->stages as $stage) {
            $next = $first + count($stage->points);
            $on = count(array_filter(
                $this->points,
                static fn (int $point): bool => $point >= $first && $point < $next,
            ));
            if ($on > 0) {
                $meters[$stage->number] = $on * $stage->metersPerPoint();
            }
            $first = $next;
        }
        $long = array_keys(array_filter($meters, static fn (float $on): bool => $on >= self::TOUCHES_METERS));
        if ($long !== [] || $meters === []) {
            return $long;
        }
        arsort($meters);

        return [array_key_first($meters)];
    }
}
