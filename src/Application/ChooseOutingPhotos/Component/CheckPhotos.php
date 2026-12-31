<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Component;

use App\Application\CheckChoice;
use App\Application\ChooseOutingPhotos\Data\CheckedPhotos;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Application\FindActivity;
use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;

/** Each was taken on that outing. Some can be taken away without asking any service, also while one is down. */
final readonly class CheckPhotos
{
    public function __construct(
        private FindTrail $find,
        private FindActivity $activity,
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
        $picked = $this->check->of(
            $command->photoIds,
            $activity->span(),
            new InvalidValue('photoIds', 'NOT_OF_OUTING', 'One of them was not taken on this outing.'),
        );

        return $picked instanceof InvalidValue
            ? $picked
            : new CheckedPhotos($command->trail, $command->activityId, $picked);
    }
}
