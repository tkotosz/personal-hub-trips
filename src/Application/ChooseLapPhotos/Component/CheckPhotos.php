<?php

declare(strict_types=1);

namespace App\Application\ChooseLapPhotos\Component;

use App\Application\CheckChoice;
use App\Application\ChooseLapPhotos\Data\CheckedPhotos;
use App\Application\ChooseLapPhotos\Data\LapPhotos;
use App\Application\FindLake;
use App\Application\FindLap;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\InvalidValue;
use App\Domain\LapFinder;
use App\Domain\NoSuchLake;

/**
 * Each was taken between the times its page gives (`FoundLap::spanOfChoice()`), so nothing the owner can pick is
 * refused.
 * Some can be taken away without asking any service, also while one is down.
 */
final readonly class CheckPhotos
{
    public function __construct(
        private FindLake $find,
        private Activities $activities,
        private LapFinder $finder,
        private CheckChoice $check,
    ) {
    }

    public function __invoke(LapPhotos $command): CheckedPhotos|InvalidValue|NoSuchLake
    {
        $lake = $this->find->by($command->lake);
        if ($lake instanceof NoSuchLake) {
            return $lake;
        }
        $lap = FindLap::of($lake, $command->lap);
        if ($lap instanceof InvalidValue) {
            return $lap;
        }
        $fewer = $lap->photos?->fewer($command->photoIds);
        if ($fewer !== null) {
            return new CheckedPhotos($command->lake, $command->lap, $fewer, areNew: false);
        }
        $rides = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $activity): bool => $activity->id->isIn($lap->activities),
        ));
        if (count($rides) < count($lap->activities)) {
            return new InvalidValue('lapId', 'NOT_FOUND', 'The hub no longer has one of its rides.');
        }
        $picked = $this->check->of(
            $command->photoIds,
            $this->finder->measure($lake, $rides, $lap->isPart)->spanOfChoice($lake->zone),
            new InvalidValue('photoIds', 'NOT_OF_LAP', 'One of them was not taken on this lap.'),
        );

        return $picked instanceof InvalidValue
            ? $picked
            : new CheckedPhotos($command->lake, $command->lap, $picked);
    }
}
