<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Component;

use App\Application\ShowLakes\Data\AskedLakes;
use App\Application\TakeLaps;
use App\Domain\Lake;
use App\Domain\NoSuchLake;

/** What the hub finds among the activities is a lap from now on: nobody has to ask for it. */
final readonly class KeepNewLaps
{
    public function __construct(private TakeLaps $laps)
    {
    }

    public function __invoke(AskedLakes $asked): AskedLakes|NoSuchLake
    {
        $lakes = [];
        foreach ($asked->found->lakes as $lake) {
            $lake = $this->laps->take($lake, $asked->activities);
            // one may have been removed in the meantime
            if ($lake instanceof Lake) {
                $lakes[] = $lake;
            }
        }

        return $lakes === [] && $asked->found->query->lakeId !== null ? new NoSuchLake() : $asked->with($lakes);
    }
}
