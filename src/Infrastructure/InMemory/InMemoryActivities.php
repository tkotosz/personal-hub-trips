<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Recording;
use App\Domain\SourceUnavailable;
use App\Domain\Span;

/** Activities a test makes up. */
final class InMemoryActivities implements Activities
{
    /** @var list<Activity> */
    public array $activities = [];
    /** @var array<string, Recording> by the activity's id */
    public array $recordings = [];
    public bool $areRecordingsReadable = true;
    /** @var list<string> the ids whose recordings were read */
    public array $read = [];

    public function in(Span $span): array
    {
        $started = array_values(array_filter(
            $this->activities,
            static fn (Activity $activity): bool => $span->holds($activity->startedAt),
        ));
        usort($started, static fn (Activity $a, Activity $b): int => $a->startedAt <=> $b->startedAt);

        return $started;
    }

    public function recordings(array $ids): array
    {
        if (!$this->areRecordingsReadable) {
            throw new SourceUnavailable('The files are not there');
        }
        $recordings = [];
        foreach ($ids as $id) {
            $this->read[] = $id->asString();
            $recordings[$id->asString()] = $this->recordings[$id->asString()] ?? Recording::of([]);
        }

        return $recordings;
    }
}
