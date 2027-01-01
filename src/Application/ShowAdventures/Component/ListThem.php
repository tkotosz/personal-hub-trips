<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures\Component;

use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ReadModel\ListedAdventure;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use App\Application\ShowAdventures\ReadModel\ListedTrail;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\Corridor;
use App\Domain\Day;
use App\Domain\Photo;
use App\Domain\Photos;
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
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventuresQuery $query): ListedAdventures
    {
        $trips = $this->trips->all();
        $trails = $this->trails->all();
        $activities = array_any($trails, static fn (Trail $trail): bool => $trail->outings() !== [])
            ? $this->activities->all()
            : [];
        // what was said about activities that are gone is not on their pages
        $trails = array_map(static fn (Trail $trail): Trail => $trail->onlyWith($activities), $trails);
        $covers = $this->photos->of(array_values(array_filter(array_map(
            static fn (Trip|Trail $adventure) => $adventure->coverPhoto(),
            [...$trips, ...$trails],
        ))));
        $shares = $this->shares->all();
        $pages = $this->pages->all();

        $listed = array_map(
            fn (Trip $trip): ListedAdventure => new ListedAdventure(
                $trip->id,
                $trip->name,
                null,
                $trip->period->first(),
                $trip->period->last(),
                $this->stateOf($trip),
                self::cover($trip, $covers),
                isset($shares[$trip->id->asString()]),
                isset($pages[$trip->id->asString()]),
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

    private function stateOf(Trip $trip): AdventureState
    {
        $today = Day::of($this->clock->now(), $trip->zone);

        return match (true) {
            $today->isBefore($trip->period->first()) => AdventureState::Planned,
            $trip->period->last()->isBefore($today) => AdventureState::Finished,
            default => AdventureState::Ongoing,
        };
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
        );
    }

    /** @param array<string, Photo> $covers */
    private static function cover(Trip|Trail $adventure, array $covers): ?Photo
    {
        return $covers[$adventure->coverPhoto()?->asString() ?? ''] ?? null;
    }
}
