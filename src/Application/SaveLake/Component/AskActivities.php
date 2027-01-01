<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Component;

use App\Application\SaveLake\Data\CheckedLake;
use App\Domain\Activities;

/** The laps are looked for among them. When they can't be had nothing is saved: it would have the laps of another loop. */
final readonly class AskActivities
{
    public function __construct(private Activities $activities)
    {
    }

    public function __invoke(CheckedLake $checked): CheckedLake
    {
        return $checked->values->touchTheLoop() ? $checked->among($this->activities->all()) : $checked;
    }
}
