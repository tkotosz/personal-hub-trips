<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\ShowTrail\Data\CountedTrail;
use App\Application\ShowTrail\Data\MeasuredTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Photos;
use App\Domain\Span;

/** How many photos were taken on each outing, and the places it reached, asked for at the same time. */
final readonly class AskServices
{
    public function __construct(private Activities $activities, private Photos $photos)
    {
    }

    public function __invoke(MeasuredTrail $measured): CountedTrail
    {
        $asked = $this->photos->count(array_map(
            static fn (OnTrail $outing): Span => $outing->activity->span(),
            $measured->outings,
        ));
        $activities = $this->activities->withPlaces(array_map(
            static fn (OnTrail $outing): Activity => $outing->activity,
            $measured->outings,
        ));
        $outings = $counts = [];
        foreach ($asked->answer() as $number => $count) {
            $outing = $measured->outings[$number];
            $outings[] = new OnTrail($activities[$number] ?? $outing->activity, $outing->passage);
            $counts[$outing->activity->id->asString()] = $count;
        }

        return new CountedTrail($measured->trail, $measured, $outings, $measured->photos, $counts);
    }
}
