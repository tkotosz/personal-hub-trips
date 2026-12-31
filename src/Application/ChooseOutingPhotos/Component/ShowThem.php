<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Component;

use App\Application\ChooseOutingPhotos\Data\CheckedPhotos;
use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Photos;
use App\Domain\Trail;

/** The large pictures are asked for first: when that fails nothing is chosen, and the owner tries again. */
final readonly class ShowThem
{
    public function __construct(private FindTrail $find, private Photos $photos)
    {
    }

    public function __invoke(CheckedPhotos $checked): Trail|InvalidValue|NoSuchTrail
    {
        if ($checked->areNew && $checked->photos->photos !== []) {
            $this->photos->wantLarge($checked->photos->photos);
        }

        return $this->find->change($checked->trail, static function (Trail $trail) use ($checked) {
            $outing = FindOuting::of($trail, $checked->activityId);

            return $outing instanceof InvalidValue ? $outing : $trail->answered($outing->showing($checked->photos));
        });
    }
}
