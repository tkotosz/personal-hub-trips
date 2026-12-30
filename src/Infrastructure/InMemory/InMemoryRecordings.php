<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Activity;
use App\Domain\Recording;
use App\Domain\Recordings;

/** The recordings in memory: for the tests. */
final class InMemoryRecordings implements Recordings
{
    /** @var array<string, array{string, Recording}> its version and itself, by the activity's id */
    private array $recordings = [];

    public function of(array $activities): array
    {
        $kept = [];
        foreach ($activities as $activity) {
            [$version, $recording] = $this->recordings[$activity->id->asString()] ?? ['', null];
            if ($recording !== null && $version === $activity->version()) {
                $kept[$activity->id->asString()] = $recording;
            }
        }

        return $kept;
    }

    public function keep(Activity $activity, Recording $recording): void
    {
        $this->recordings[$activity->id->asString()] = [$activity->version(), $recording];
    }
}
