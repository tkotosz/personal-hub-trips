<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Component;

use App\Application\CheckChoice;
use App\Application\ChooseOutingPhotos\Data\CheckedPhotos;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Application\FindActivity;
use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Application\ReadRecordings;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;

/**
 * Each was taken on the day of that outing, or before it ended and shortly after. Some can be taken away without asking
 * any service, also while one is down.
 */
final readonly class CheckPhotos
{
    public function __construct(
        private FindTrail $find,
        private FindActivity $activity,
        private ReadRecordings $recordings,
        private CheckChoice $check,
    ) {
    }

    public function __invoke(OutingPhotos $command): CheckedPhotos|InvalidValue|NoSuchTrail
    {
        $trail = $this->find->by($command->trail);
        if ($trail instanceof NoSuchTrail) {
            return $trail;
        }
        $outing = FindOuting::of($trail, $command->activityId);
        if ($outing instanceof InvalidValue) {
            return $outing;
        }
        $fewer = $outing->photos?->fewer($command->photoIds);
        if ($fewer !== null) {
            return new CheckedPhotos($command->trail, $command->activityId, $fewer, areNew: false);
        }
        $activity = $this->activity->by($command->activityId);
        if ($activity instanceof InvalidValue) {
            return $activity;
        }
        $recording = $this->recordings->of([$activity])[$activity->id->asString()] ?? null;
        $picked = $this->check->of(
            $command->photoIds,
            $activity->endingWith($recording)->spanOfChoice($trail->zone),
            new InvalidValue('photoIds', 'NOT_OF_OUTING', 'One of them was not taken on this outing.'),
        );

        return $picked instanceof InvalidValue
            ? $picked
            : new CheckedPhotos($command->trail, $command->activityId, $picked);
    }
}
