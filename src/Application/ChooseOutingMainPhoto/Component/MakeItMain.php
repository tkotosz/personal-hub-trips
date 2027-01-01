<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingMainPhoto\Component;

use App\Application\ChooseOutingMainPhoto\Data\OutingMainPhoto;
use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;

/** As with the cover, photos the hub suggested stay a suggestion. */
final readonly class MakeItMain
{
    public function __construct(private FindTrail $find)
    {
    }

    public function __invoke(OutingMainPhoto $command): Trail|InvalidValue|NoSuchTrail
    {
        $photo = $command->photoId === null ? null : HubId::from($command->photoId, 'photoId');
        if ($photo instanceof InvalidValue) {
            return $photo;
        }

        return $this->find->change($command->trail, static function (Trail $trail) use ($command, $photo) {
            $outing = FindOuting::of($trail, $command->activityId);
            if ($outing instanceof InvalidValue) {
                return $outing;
            }

            return $photo === null || $photo->isIn($outing->photos->photos ?? [])
                ? $trail->answered($outing->withMainPhoto($photo))
                : new InvalidValue('photoId', 'NOT_OF_OUTING', 'This photo is not among those shown of this outing.');
        });
    }
}
