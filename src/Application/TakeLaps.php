<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activity;
use App\Domain\DrawnLake;
use App\Domain\FoundLap;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\LapFinder;
use App\Domain\NoSuchLake;
use Psr\Clock\ClockInterface;

/**
 * A lap the hub finds among the rides is kept without being asked about. The owner can say that it was none, and then
 * its rides are never found again.
 */
final readonly class TakeLaps
{
    public function __construct(
        private FindLake $find,
        private Lakes $lakes,
        private LapFinder $finder,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The lake with the laps that are new. They are looked for before the lake is locked, so what was found counts only
     * while its loop is the same: whoever gave it another one has found its laps already.
     *
     * @param list<Activity> $activities every one, the first one first
     */
    public function take(Lake $lake, array $activities): Lake|NoSuchLake
    {
        $found = $this->find($lake, $activities);

        return $found === [] ? $lake : $this->find->change(
            $lake->id->asString(),
            fn (Lake $now): Lake => $now->hasLoopOf($lake) ? $this->with($now, $found, $activities) : $now,
        );
    }

    /**
     * The same for a lake that is not kept yet, or is changed right now. A lap it has that is a part of a longer ride
     * with this loop is one from now on, whatever loop comes next.
     *
     * @param list<Activity> $activities every one, the first one first
     */
    public function into(Lake $lake, array $activities): Lake
    {
        $drawn = DrawnLake::of($lake, $activities, $this->finder);
        foreach ([...$drawn->laps, ...$drawn->leftOut] as $lap) {
            if ($lap->found->isPart) {
                $lake = $lake->withLap($lap->lap->asPart());
            }
        }

        return $this->with($lake, $this->find($lake, $activities), $activities);
    }

    /**
     * @param list<Activity> $activities
     * @return list<FoundLap>
     */
    private function find(Lake $lake, array $activities): array
    {
        return $this->finder->find(
            $lake,
            $lake->withoutLapsThatLostARide($activities)->notInALap($activities),
            $this->clock->now(),
        );
    }

    /**
     * @param list<FoundLap> $found one with a ride that is in a lap by now is passed over
     * @param list<Activity> $activities
     */
    private function with(Lake $lake, array $found, array $activities): Lake
    {
        foreach ($found as $lap) {
            $free = $lake->withoutLapsThatLostARide($activities)->notInALap($lap->rides);
            if (count($free) === count($lap->rides)) {
                $lake = $lake->withNewLap(Lap::of(
                    $this->lakes->nextId(),
                    array_map(static fn (Activity $ride): HubId => $ride->id, $lap->rides),
                    isByHand: false,
                    isPart: $lap->isPart,
                ));
            }
        }

        return $lake;
    }
}
