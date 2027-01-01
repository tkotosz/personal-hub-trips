<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Component;

use App\Application\FindLake;
use App\Application\SaveLake\Data\CheckedLake;
use App\Application\TakeLaps;
use App\Domain\AdventureId;
use App\Domain\Lake;
use App\Domain\Lap;
use App\Domain\NoSuchLake;
use App\Domain\SitePages;

/** With another loop, the laps nobody touched are found anew within the same change. */
final readonly class KeepIt
{
    public function __construct(private FindLake $find, private TakeLaps $laps, private SitePages $pages)
    {
    }

    public function __invoke(CheckedLake $checked): Lake|NoSuchLake
    {
        if ($checked->isNew) {
            $lake = $this->saved($checked->lake, $checked);
            $this->find->add($lake);

            return $lake;
        }

        return $this->find->change($checked->lake->id->asString(), function (Lake $lake) use ($checked): Lake {
            $saved = $this->saved($lake, $checked);
            if (!$saved->hasPage) {
                $this->pages->takeOff(AdventureId::of($saved));
            }

            return $saved;
        });
    }

    private function saved(Lake $lake, CheckedLake $checked): Lake
    {
        $saved = $checked->values->on($lake);

        return $saved->hasLoopOf($lake) ? $saved : $this->laps->into(
            $saved->withLaps(array_values(array_filter(
                $saved->laps,
                static fn (Lap $lap): bool => !$lap->isUntouched(),
            ))),
            $checked->activities,
        );
    }
}
