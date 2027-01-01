<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's activities, in the service activities. */
interface Activities
{
    /**
     * @return list<Activity> those that started then, the first one first
     * @throws SourceUnavailable
     */
    public function in(Span $span): array;

    /**
     * @return list<Activity> every one, the first one first, without its weather and the places it reached
     * @throws SourceUnavailable
     */
    public function all(): array;

    /**
     * @param list<Activity> $activities
     * @return list<Activity> the same, with the towns and summits they reached
     * @throws SourceUnavailable
     */
    public function withPlaces(array $activities): array;

    /**
     * What was recorded on some of them.
     *
     * @param list<HubId> $ids
     * @return array<string, Recording> by the activity's id; an empty one when it has no recording (it was written in
     *                                  by hand), and none of an activity whose recording can't be read now
     */
    public function recordings(array $ids): array;
}
