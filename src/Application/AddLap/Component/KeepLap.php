<?php

declare(strict_types=1);

namespace App\Application\AddLap\Component;

use App\Application\AddLap\Data\CheckedRides;
use App\Application\FindLake;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\NoSuchLake;

/** One of exactly these rides that the owner said no to counts again. */
final readonly class KeepLap
{
    public function __construct(private FindLake $find, private Lakes $lakes)
    {
    }

    public function __invoke(CheckedRides $checked): Lake|InvalidValue|NoSuchLake
    {
        return $this->find->change($checked->lake, function (Lake $lake) use ($checked): Lake|InvalidValue {
            $leftOut = array_find($lake->laps, static fn (Lap $lap): bool => $lap->isOf($checked->rides));
            $lap = $leftOut?->said(true) ?? Lap::of($this->lakes->nextId(), $checked->rides, isByHand: true);

            return $leftOut?->isLap === true || $lake->hasCountedARideOf($lap)
                ? new InvalidValue('activityIds', 'ALREADY_IN_LAP', 'One of them is in another lap around this lake.')
                : $lake->withLap($lap);
        });
    }
}
