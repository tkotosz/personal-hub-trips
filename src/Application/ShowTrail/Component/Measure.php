<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\ShowTrail\Data\FoundTrail;
use App\Application\ShowTrail\Data\MeasuredTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Domain\Activities;
use App\Domain\Corridor;

/** Every activity against the trail: those the owner said yes to, and those that may be part of it too. */
final readonly class Measure
{
    public function __construct(private Activities $activities)
    {
    }

    public function __invoke(FoundTrail $found): MeasuredTrail
    {
        $corridor = Corridor::of($found->line);
        $outings = $asked = $declined = [];
        foreach ($this->activities->all() as $activity) {
            $answer = $found->trail->answer($activity->id);
            if ($answer?->isPart === true) {
                $outings[] = new OnTrail($activity, $corridor->passageOf($activity));
            } elseif ($answer !== null) {
                $declined[] = $activity;
            } elseif ($found->trail->kind->takes($activity->sport)) {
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
            $found->trail,
            $found->line,
            $outings,
            $asked,
            $declined,
            $found->site,
            $found->siteSource,
            $found->photosSeen,
        );
    }
}
