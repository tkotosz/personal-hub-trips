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
     * What was recorded on some of them.
     *
     * @param list<HubId> $ids
     * @return array<string, Recording> by the activity's id; an empty one when nothing was recorded, and none of an
     *                                  activity whose recording can't be read now
     */
    public function recordings(array $ids): array;
}
