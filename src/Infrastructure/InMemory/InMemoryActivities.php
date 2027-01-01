<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Recording;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use Closure;

/** Activities a test makes up. */
final class InMemoryActivities implements Activities
{
    /** @var list<Activity> */
    public array $activities = [];
    /** @var array<string, Recording> by the activity's id; one that is not here was written in by hand */
    public array $recordings = [];
    public bool $isReachable = true;
    public bool $areRecordingsReadable = true;
    /** @var list<string> the ids whose recordings were read */
    public array $read = [];
    /** What happens while all of them are asked for, once: for changes that come in between. */
    public ?Closure $meanwhile = null;

    public function in(Span $span): array
    {
        $this->reach();
        $started = array_values(array_filter(
            $this->activities,
            static fn (Activity $activity): bool => $span->holds($activity->startedAt),
        ));
        usort($started, static fn (Activity $a, Activity $b): int => $a->startedAt <=> $b->startedAt);

        return $started;
    }

    public function all(): array
    {
        $this->reach();
        [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
        if ($meanwhile !== null) {
            $meanwhile();
        }
        $all = array_map(
            static fn (Activity $activity): Activity => $activity->reaching([], []),
            $this->activities,
        );
        usort($all, static fn (Activity $a, Activity $b): int => $a->startedAt <=> $b->startedAt);

        return $all;
    }

    public function withPlaces(array $activities): array
    {
        return array_map(fn (Activity $activity): Activity => array_find(
            $this->activities,
            static fn (Activity $known): bool => $known->id->equals($activity->id),
        ) ?? $activity, $activities);
    }

    public function recordings(array $ids): array
    {
        $recordings = [];
        foreach ($ids as $id) {
            $recording = $this->recordings[$id->asString()] ?? null;
            if ($recording === null || $this->areRecordingsReadable) {
                $this->read[] = $id->asString();
                $recordings[$id->asString()] = $recording ?? Recording::of([]);
            }
        }

        return $recordings;
    }

    private function reach(): void
    {
        if (!$this->isReachable) {
            throw new SourceUnavailable('Out of reach');
        }
    }
}
