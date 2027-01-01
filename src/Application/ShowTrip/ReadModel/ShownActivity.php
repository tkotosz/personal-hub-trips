<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Activity;

final readonly class ShownActivity
{
    /** @param list<int> $heights along its way, in meters */
    public function __construct(public Activity $activity, public array $heights)
    {
    }

    /** How far down it went, by its climb and where it began and ended. Null without its climb or its heights. */
    public function elevationLossMeters(): ?float
    {
        $climb = $this->activity->elevationGainMeters;
        if ($climb === null || $this->heights === []) {
            return null;
        }

        return max(0.0, $climb - ($this->heights[count($this->heights) - 1] - $this->heights[0]));
    }

    /**
     * Of several together. Null when none says it, and when one that has a climb does not: a part of it would be
     * a wrong number.
     *
     * @param list<self> $activities
     */
    public static function lossOf(array $activities): ?float
    {
        $loss = null;
        foreach ($activities as $shown) {
            $its = $shown->elevationLossMeters();
            if ($its !== null) {
                $loss = ($loss ?? 0.0) + $its;
            } elseif ($shown->activity->elevationGainMeters > 0) {
                return null;
            }
        }

        return $loss;
    }
}
