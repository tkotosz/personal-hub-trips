<?php

declare(strict_types=1);

namespace App\Application\AddLap\Component;

use App\Application\AddLap\Data\CheckedRides;
use App\Application\FindLake;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\LapFinder;
use App\Domain\NoSuchLake;

/**
 * One of exactly these rides that the owner said no to counts again. Adding it says anew what it is: with the loop the
 * lake has now it is a part of its ride, or all of it.
 */
final readonly class KeepLap
{
    public function __construct(private FindLake $find, private Lakes $lakes, private LapFinder $finder)
    {
    }

    public function __invoke(CheckedRides $checked): Lake|InvalidValue|NoSuchLake
    {
        return $this->find->change($checked->lake, function (Lake $lake) use ($checked): Lake|InvalidValue {
            $rides = array_map(static fn (Activity $ride): HubId => $ride->id, $checked->rides);
            $leftOut = array_find($lake->laps, static fn (Lap $lap): bool => $lap->isOf($rides));
            $isPart = $this->finder->measure($lake, $checked->rides, isPart: false)->isPart;
            $lap = $leftOut?->said(true)->asPart($isPart)
                ?? Lap::of($this->lakes->nextId(), $rides, isByHand: true, isPart: $isPart);

            return $leftOut?->isLap === true
                || $lake->withoutLapsThatLostARide($checked->activities)->hasCountedARideOf($lap)
                ? new InvalidValue('activityIds', 'ALREADY_IN_LAP', 'One of them is in another lap around this lake.')
                : $lake->withNewLap($lap);
        });
    }
}
