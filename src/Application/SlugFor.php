<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\SitePages;
use App\Domain\Slug;
use Psr\Clock\ClockInterface;

/** What the address of a trip or a trail on the owner's site is called until the owner calls it something else. */
final readonly class SlugFor
{
    public function __construct(private SitePages $pages, private ClockInterface $clock)
    {
    }

    /** The one it has or had, else one made from its name and the year it began that is no other's. */
    public function of(ShownTrip|ShownTrail $shown): Slug
    {
        $adventure = $shown instanceof ShownTrip ? $shown->trip : $shown->trail;
        $id = AdventureId::of($adventure);
        $had = $this->pages->slugOf($id);
        if ($had !== null) {
            return $had;
        }
        // an outing visitors can't see yet does not say that the trail has begun
        $now = $this->clock->now();
        $first = $shown instanceof ShownTrip ? $shown->trip->period->first() : array_find(
            $shown->outings,
            static fn (ShownOuting $outing): bool => $outing->activity->isLongOver($adventure->zone, $now),
        )?->day;
        $suggested = Slug::suggested($adventure->name, $first, match ($id->kind) {
            AdventureKind::Trip => 'trip',
            AdventureKind::Trail => 'trail',
            AdventureKind::Lake => 'lake',
        });
        $slug = $suggested;
        for ($number = 2; !$this->pages->isFree($slug, $id); $number++) {
            $slug = $suggested->numbered($number);
        }

        return $slug;
    }
}
