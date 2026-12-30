<?php

declare(strict_types=1);

namespace App\Domain;

/** The recordings of activities that were read once, kept: reading one means reading its whole file. */
interface Recordings
{
    /**
     * @param list<Activity> $activities
     * @return array<string, Recording> by the activity's id; without those not kept, or of an older version
     */
    public function of(array $activities): array;

    public function keep(Activity $activity, Recording $recording): void;
}
