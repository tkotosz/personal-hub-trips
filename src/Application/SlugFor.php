<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureId;
use App\Domain\Day;
use App\Domain\SitePages;
use App\Domain\Slug;
use Psr\Clock\ClockInterface;

/** What the address of a trip, a trail or a lake on the owner's site is called until the owner calls it something else. */
final readonly class SlugFor
{
    public function __construct(private SitePages $pages, private ClockInterface $clock)
    {
    }

    /** The one it has or had, else one made from its name, and the year a trip or a trail began, that is no other's. */
    public function of(ShownTrip|ShownTrail|ShownLake $shown): Slug
    {
        $id = AdventureId::of(match (true) {
            $shown instanceof ShownTrip => $shown->trip,
            $shown instanceof ShownTrail => $shown->trail,
            $shown instanceof ShownLake => $shown->lake,
        });
        $had = $this->pages->slugOf($id);
        if ($had !== null) {
            return $had;
        }
        $suggested = match (true) {
            $shown instanceof ShownTrip
                => Slug::suggested($shown->trip->name->asString(), $shown->trip->period->first(), 'trip'),
            $shown instanceof ShownTrail
                => Slug::suggested($shown->trail->name->asString(), $this->began($shown), 'trail'),
            $shown instanceof ShownLake => Slug::suggested(SiteLakeCopy::nameOf($shown->lake), null, 'lake'),
        };
        $slug = $suggested;
        for ($number = 2; !$this->pages->isFree($slug, $id); $number++) {
            $slug = $suggested->numbered($number);
        }

        return $slug;
    }

    /** An outing visitors can't see yet does not say that the trail has begun. */
    private function began(ShownTrail $shown): ?Day
    {
        $now = $this->clock->now();

        return array_find(
            $shown->outings,
            static fn (ShownOuting $outing): bool => $outing->activity->isLongOver($shown->trail->zone, $now),
        )?->day;
    }
}
