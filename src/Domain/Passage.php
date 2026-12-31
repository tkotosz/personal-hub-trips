<?php

declare(strict_types=1);

namespace App\Domain;

/** What an activity had to do with a trail. */
final readonly class Passage
{
    /** What is shorter is a crossing, or a walk around a village the trail goes through. */
    private const float TOUCHES_METERS = 1000.0;
    private const float MOSTLY = 0.5;
    /** Starting a little before a stage, or going on a little after it, is not about the stage next to it. */
    private const float OF_THE_OUTING = 0.2;
    private const float OF_THE_STAGE = 0.5;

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

    /**
     * The numbers of the stages it was about: it did half of the stage, or a kilometer of it that was a fifth or more
     * of what it did of the trail. When that is none, the one it did most of.
     *
     * @return list<int>
     */
    public function stagesOf(TrailLine $line): array
    {
        $about = [];
        $most = null;
        $longest = 0.0;
        foreach ($this->pointsByStage($line) as $i => $points) {
            $stage = $line->stages[$i];
            $meters = count($points) * $stage->metersPerPoint();
            $isLong = $meters >= max(self::TOUCHES_METERS, self::OF_THE_OUTING * $this->meters);
            if ($isLong || count($points) >= self::OF_THE_STAGE * count($stage->points)) {
                $about[] = $stage->number;
            }
            if ($meters > $longest) {
                $longest = $meters;
                $most = $stage->number;
            }
        }

        return $about === [] && $most !== null ? [$most] : $about;
    }

    /** @return list<int> its points on the stages it was about */
    public function pointsAbout(TrailLine $line): array
    {
        $stages = $this->stagesOf($line);

        return array_merge(...array_filter(
            $this->pointsByStage($line),
            static fn (int $i): bool => in_array($line->stages[$i]->number, $stages, true),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** @return list<list<int>> its points on each stage */
    private function pointsByStage(TrailLine $line): array
    {
        $byStage = [];
        $first = 0;
        foreach ($line->stages as $stage) {
            $next = $first + count($stage->points);
            $byStage[] = array_values(array_filter(
                $this->points,
                static fn (int $point): bool => $point >= $first && $point < $next,
            ));
            $first = $next;
        }

        return $byStage;
    }
}
