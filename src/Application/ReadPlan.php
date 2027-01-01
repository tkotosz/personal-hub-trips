<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanHead;
use App\Domain\Trails;
use App\Domain\TrailStage;
use App\Domain\Trips;
use App\Domain\Uuid;

/** The plan of a trip as a whole, as the app, Claude or the console gives it. */
final readonly class ReadPlan
{
    public function __construct(private Trips $trips, private Trails $trails)
    {
    }

    /** @param int $days how many the trip has */
    public function head(Given $given, PlanHead $before, int $days, GivenFiles $files): PlanHead
    {
        $head = $before->changed($given, fn (): string => $this->trips->nextId()->asString(), $days, $files);
        if (!$given->isSaid('trailId') && !$given->isSaid('stages')) {
            return $head;
        }
        $trail = $head->fields['trailId'];
        $line = $trail === null ? null : $this->trails->line(Uuid::fromTrusted($trail));
        if ($trail !== null && $line === null) {
            $given->wrong('trailId', 'NOT_FOUND', 'There is no such trail.');
        }
        $numbers = array_map(static fn (TrailStage $stage): int => $stage->number, $line->stages ?? []);
        if (($trail === null || $line !== null) && array_diff($head->fields['stages'], $numbers) !== []) {
            $given->wrong('stages', 'NOT_FOUND', 'These are numbers of stages of the trail it is on.');
        }

        return $head;
    }
}
