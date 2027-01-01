<?php

declare(strict_types=1);

namespace App\Application\ChangeLap\Component;

use App\Application\ChangeLap\Data\LapChange;
use App\Application\FindLake;
use App\Application\FindLap;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use App\Domain\Words;

/** All of the change, or nothing of it. No service is asked: what the owner takes away is gone at once. */
final readonly class ApplyChange
{
    public function __construct(private FindLake $find)
    {
    }

    public function __invoke(LapChange $change): Lake|InvalidValue|NoSuchLake
    {
        return $this->find->change(
            $change->lake,
            static fn (Lake $lake): Lake|InvalidValue => self::changed($lake, $change),
        );
    }

    private static function changed(Lake $lake, LapChange $change): Lake|InvalidValue
    {
        $lap = FindLap::of($lake, $change->lap);
        if ($lap instanceof InvalidValue) {
            return $lap;
        }
        $title = $change->title === null ? $lap->title : Words::line($change->title, 'title');
        if ($title instanceof InvalidValue) {
            return $title;
        }
        $why = $change->notFastestBecause === null
            ? $lap->notFastest
            : Words::line($change->notFastestBecause, 'notFastestBecause');
        if ($why instanceof InvalidValue) {
            return $why;
        }
        $changed = $lap->said($change->isLap ?? $lap->isLap)->titled($title)->notTheFastest($why);

        // since it was left out, its rides may have become another one
        return $changed->isLap && $lake->hasCountedARideOf($changed)
            ? new InvalidValue('isLap', 'ALREADY_IN_LAP', 'One of its rides is in another lap around this lake.')
            : $lake->withLap($changed);
    }
}
