<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures\Component;

use App\Application\PlannedOutings;
use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ReadModel\ListedAdventure;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use App\Application\ShowAdventures\ReadModel\ListedTrail;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Corridor;
use App\Domain\Day;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\TripPlans;
use App\Domain\Shares;
use App\Domain\SitePages;
use App\Domain\Trail;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use App\Domain\Trails;
use App\Domain\Trip;
use App\Domain\Trips;
use Psr\Clock\ClockInterface;

final readonly class ListThem
{
    public function __construct(
        private Trips $trips,
        private Trails $trails,
        private Shares $shares,
        private SitePages $pages,
        private Activities $activities,
        private Photos $photos,
        private TripPlans $plans,
        private PlannedOutings $outings,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventuresQuery $query): ListedAdventures
    {
        $trips = $this->trips->all();
        $trails = $this->trails->all();
        $onTrails = $this->plans->onTrails();
        $hasOutings = static fn (Trail $trail): bool => $trail->outings() !== [];
        $activities = $onTrails !== [] || array_any($trails, $hasOutings) ? $this->activities->all() : [];
        // what was said about activities that are gone is not on their pages
        $trails = array_map(fn (Trail $trail): Trail
            => $this->withPlanned($trail, $onTrails, $activities)->onlyWith($activities), $trails);
        $covers = $this->photos->of(array_values(array_filter(array_map(
            static fn (Trip|Trail $adventure) => $adventure->coverPhoto(),
            [...$trips, ...$trails],
        ))))->answer();
        $shares = $this->shares->all();
        $pages = $this->pages->all();
        $planned = $this->plans->planned();
        $now = $this->clock->now();

        $listed = array_map(
            static fn (Trip $trip): ListedAdventure => new ListedAdventure(
                $trip->id,
                $trip->name,
                null,
                $trip->period->first(),
                $trip->period->last(),
                $trip->period->stateAt($now, $trip->zone),
                self::cover($trip, $covers),
                isset($shares[$trip->id->asString()]),
                isset($pages[$trip->id->asString()]),
                isset($planned[$trip->id->asString()]),
            ),
            $trips,
        );
        foreach ($trails as $trail) {
            $line = $this->trails->line($trail->id);
            if ($line !== null) {
                $listed[] = self::trail(
                    $trail,
                    $line,
                    $activities,
                    self::cover($trail, $covers),
                    isset($pages[$trail->id->asString()]),
                );
            }
        }
        // one nothing was done of yet is something to come
        usort($listed, static fn (ListedAdventure $a, ListedAdventure $b): int
            => [$b->to?->asString() ?? '9', $b->id->asString()] <=> [$a->to?->asString() ?? '9', $a->id->asString()]);

        return new ListedAdventures($listed);
    }

    /**
     * @param array<string, non-empty-list<PlannedTrip>> $onTrails
     * @param list<Activity> $activities
     */
    private function withPlanned(Trail $trail, array $onTrails, array $activities): Trail
    {
        $planned = $onTrails[$trail->id->asString()] ?? [];
        $line = $planned === [] ? null : $this->trails->line($trail->id);
        $taken = $line === null
            ? $trail
            : $this->outings->take($trail, $planned, Corridor::of($line), $activities);

        return $taken instanceof Trail ? $taken : $trail;
    }

    /** @param list<Activity> $activities the first one first */
    private static function trail(
        Trail $trail,
        TrailLine $line,
        array $activities,
        ?Photo $cover,
        bool $isOnSite,
    ): ListedAdventure {
        $outings = array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => $trail->has($activity->id),
        ));
        $progress = TrailProgress::of(
            $line,
            $outings === [] ? [] : array_map(Corridor::of($line)->passageOf(...), $outings),
        );
        $days = array_map(static fn (Activity $outing): Day => Day::of($outing->startedAt, $trail->zone), $outings);

        return new ListedAdventure(
            $trail->id,
            $trail->name,
            new ListedTrail($trail->kind, $line->meters(), $progress),
            $days[0] ?? null,
            $days[count($days) - 1] ?? null,
            $progress->state(),
            $cover,
            false,
            $isOnSite,
            false,
        );
    }

    /** @param array<string, Photo> $covers */
    private static function cover(Trip|Trail $adventure, array $covers): ?Photo
    {
        return $covers[$adventure->coverPhoto()?->asString() ?? ''] ?? null;
    }
}
