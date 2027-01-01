<?php

declare(strict_types=1);

namespace App\Application\ChooseLapPhotos\Component;

use App\Application\ChooseLapPhotos\Data\CheckedPhotos;
use App\Application\FindLake;
use App\Application\FindLap;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use App\Domain\Photos;

/** The large pictures are asked for first: when that fails nothing is chosen, and the owner tries again. */
final readonly class ShowThem
{
    public function __construct(private FindLake $find, private Photos $photos)
    {
    }

    public function __invoke(CheckedPhotos $checked): Lake|InvalidValue|NoSuchLake
    {
        $photos = $checked->photos->photos;
        if ($checked->areNew && $photos !== []) {
            $this->photos->wantLarge($photos);
        }

        return $this->find->change($checked->lake, static function (Lake $lake) use ($checked, $photos) {
            $lap = FindLap::of($lake, $checked->lap);

            return $lap instanceof InvalidValue
                ? $lap
                : $lake->withLap($lap->showing($photos === [] ? null : $checked->photos));
        });
    }
}
