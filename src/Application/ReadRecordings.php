<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Recording;
use App\Domain\Recordings;

/** The recordings of activities: those kept, and the others read now. */
final readonly class ReadRecordings
{
    public function __construct(private Activities $activities, private Recordings $recordings)
    {
    }

    /**
     * @param list<Activity> $activities
     * @return array<string, Recording> by the activity's id, without those that can't be read now
     */
    public function of(array $activities): array
    {
        $kept = $this->recordings->of($activities);
        $missing = array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => !isset($kept[$activity->id->asString()]),
        ));
        $read = $this->activities->recordings(array_map(
            static fn (Activity $activity): HubId => $activity->id,
            $missing,
        ));
        foreach ($missing as $activity) {
            // without one the page is shown without what it says, and it is read the next time
            $recording = $read[$activity->id->asString()] ?? null;
            if ($recording !== null) {
                $this->recordings->keep($activity, $recording);
                $kept[$activity->id->asString()] = $recording;
            }
        }

        return $kept;
    }
}
