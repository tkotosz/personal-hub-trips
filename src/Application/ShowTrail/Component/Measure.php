<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\PlannedOutings;
use App\Application\ShowTrail\Data\FoundTrail;
use App\Application\ShowTrail\Data\MeasuredTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Domain\Activities;
use App\Domain\Corridor;
use App\Domain\NoSuchTrail;
use App\Domain\Photos;
use App\Domain\Plan\TripPlans;

/** Every activity against the trail: those that are part of it, and those that may be. */
final readonly class Measure
{
    public function __construct(
        private Activities $activities,
        private Photos $photos,
        private TripPlans $plans,
        private PlannedOutings $outings,
    ) {
    }

    public function __invoke(FoundTrail $found): MeasuredTrail|NoSuchTrail
    {
        $corridor = Corridor::of($found->line);
        // on their way while the activities are read
        $photos = $this->photos->of($found->trail->photos());
        $activities = $this->activities->all();
        $planned = $this->plans->onTrails()[$found->trail->id->asString()] ?? [];
        $trail = $this->outings->take($found->trail, $planned, $corridor, $activities);
        if ($trail instanceof NoSuchTrail) {
            return $trail;
        }
        $outings = $asked = $declined = [];
        foreach ($activities as $activity) {
            $answer = $trail->answer($activity->id);
            if ($answer?->isPart === true) {
                $outings[] = new OnTrail($activity, $corridor->passageOf($activity));
            } elseif ($answer !== null) {
                $declined[] = $activity;
            } elseif ($trail->kind->takes($activity->sport)) {
                $passage = $corridor->passageOf($activity);
                if ($passage->touches()) {
                    $asked[] = new OnTrail($activity, $passage);
                }
            }
        }
        usort($asked, static fn (OnTrail $a, OnTrail $b): int
            => [$b->passage->isMostlyOnIt(), $b->activity->startedAt]
                <=> [$a->passage->isMostlyOnIt(), $a->activity->startedAt]);

        return new MeasuredTrail(
            $trail,
            $found->line,
            $outings,
            $asked,
            $declined,
            $planned,
            $photos,
            $found->site,
            $found->siteSource,
            $found->photosSeen,
        );
    }
}
