<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ReadModel\ShownLap;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activity;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\LapFinder;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Trail;
use App\Domain\Trails;
use App\Domain\Trip;
use App\Domain\Trips;
use Psr\Clock\ClockInterface;

/**
 * Makes the copies visitors of the owner's site get. Always from the trip, the trail or the lake as it is at that
 * moment, so nothing the owner took away is in one, however old is what the services said.
 */
final readonly class SiteCopies
{
    public function __construct(
        private SitePages $pages,
        private Trips $trips,
        private Trails $trails,
        private Lakes $lakes,
        private SiteLakes $list,
        private LapFinder $finder,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Puts one on the site, or changes how it is shown there: its copy is as it has to be within that change, without
     * asking any service.
     *
     * @return bool false when the slug is another's: nothing changed
     */
    public function keep(SitePage $page): bool
    {
        return $this->pages->keep($page, $this->asItIs(...));
    }

    /**
     * With what the services just said.
     *
     * @param ?int $askedIn the state its page was in before they were asked (`SitePages::publish()`)
     */
    public function publish(ShownTrip|ShownTrail|ShownLake $shown, ?int $askedIn): void
    {
        $id = AdventureId::of(match (true) {
            $shown instanceof ShownTrip => $shown->trip,
            $shown instanceof ShownTrail => $shown->trail,
            $shown instanceof ShownLake => $shown->lake,
        });
        // read first: a change in between then makes the copy too old, never too new
        $page = $this->pages->of($id);
        $adventure = $this->read($id);
        if ($page !== null && $adventure !== null) {
            $source = self::sourceOf($shown);
            $this->pages->publish(
                $page,
                $askedIn,
                $source,
                $this->copy($adventure, $page, $source),
                $this->clock->now(),
            );
        }
    }

    /**
     * At once with a change of the owner's, without asking any service: what was taken away is gone. Of a lake, a new
     * one too: from its page and from the list. The page of one that no longer has any is off the site.
     */
    public function follow(Trip|Trail|Lake $changed): void
    {
        $id = AdventureId::of($changed);
        if ($changed instanceof Lake && !$changed->hasPage) {
            $this->pages->takeOff($id);
        } else {
            $this->pages->rebuild(
                $id,
                fn (SitePage $page, SiteSource $source): ?PublicCopy => $this->copy($changed, $page, $source),
            );
        }
        if ($changed instanceof Lake) {
            $this->list->rebuild(fn (SiteSource $source): ?array => $this->listOf($source, $changed));
        }
    }

    /**
     * The page of a lake, with what was just said about its rides while nobody says anything about its photos: one the
     * owner keeps off the site since must not wait for those.
     *
     * @param list<Activity> $activities every one, the first one first
     */
    public function followRides(AdventureId $lake, array $activities): void
    {
        $laps = $this->lakes->of($lake->id)->laps ?? [];
        $rides = array_values(array_filter($activities, static fn (Activity $ride): bool
            => array_any($laps, static fn (Lap $lap): bool => $ride->id->isIn($lap->activities))));
        $this->pages->rebuildWith($lake, $rides, $this->asItIs(...));
    }

    /** The list of the lakes, after the removal of one of them. */
    public function followRemoval(): void
    {
        $this->list->rebuild(fn (SiteSource $source): ?array => $this->listOf($source));
    }

    /** What the list of the lakes is called, and whether it is on the site: at once, without asking any service. */
    public function keepList(SiteLakeList $list): void
    {
        $this->list->save($list, fn (SiteSource $source): ?array => $this->listOf($source));
    }

    /** The list of the lakes, with what the services just said. */
    public function publishList(ShownLakes $shown): void
    {
        $this->list->publish(
            new SiteSource(self::ridesOf($shown->lakes), [], []),
            fn (SiteSource $source): ?array => $this->listOf($source),
            $this->clock->now(),
        );
    }

    /** Whether visitors would find nothing yet. Of a trail its way is there also while nothing was done of it. */
    public function isEmpty(ShownTrip|ShownTrail|ShownLake $shown, SitePage $page): bool
    {
        return match (true) {
            $shown instanceof ShownTrip => $this->copy($shown->trip, $page, self::sourceOf($shown)) === null,
            $shown instanceof ShownTrail => false,
            $shown instanceof ShownLake => $this->copy($shown->lake, $page, self::sourceOf($shown)) === null,
        };
    }

    /** Called while the page is locked: only now it is read what the owner says. */
    private function asItIs(SitePage $page, SiteSource $source): ?PublicCopy
    {
        $adventure = $this->read($page->adventure);

        return $adventure === null ? null : $this->copy($adventure, $page, $source);
    }

    private function read(AdventureId $id): Trip|Trail|Lake|null
    {
        return match ($id->kind) {
            AdventureKind::Trip => $this->trips->of($id->id),
            AdventureKind::Trail => $this->trails->of($id->id),
            AdventureKind::Lake => $this->lakes->of($id->id),
        };
    }

    private function copy(Trip|Trail|Lake $adventure, SitePage $page, SiteSource $source): ?PublicCopy
    {
        $now = $this->clock->now();
        if ($adventure instanceof Trip) {
            return SiteTripCopy::of($adventure, $page, $source, $now);
        }
        if ($adventure instanceof Lake) {
            return SiteLakeCopy::of($adventure, $page, $source, $this->finder, $now);
        }
        $line = $this->trails->line($adventure->id);

        return $line === null ? null : SiteTrailCopy::of($adventure, $line, $page, $source, $now);
    }

    /**
     * Called while the list is locked: only now it is read what the owner says.
     *
     * @param ?Lake $changed one that is being changed, or added: the store may not have it as it is yet
     * @return ?array<string, mixed>
     */
    private function listOf(SiteSource $source, ?Lake $changed = null): ?array
    {
        $lakes = $this->lakes->all();
        if ($changed !== null) {
            $lakes = array_filter($lakes, static fn (Lake $lake): bool => !$lake->id->equals($changed->id));
            $lakes[] = $changed;
            usort($lakes, static fn (Lake $a, Lake $b): int
                => [$b->loopMeters, $b->id->asString()] <=> [$a->loopMeters, $a->id->asString()]);
        }

        return SiteLakesCopy::of(
            $this->list->settings(),
            $lakes,
            $source,
            $this->finder,
            $this->clock->now(),
        );
    }

    /**
     * Also those of laps the owner said were none: they can say at any time that one was.
     *
     * @param list<ShownLake> $lakes
     * @return list<Activity> each once, the first one first
     */
    private static function ridesOf(array $lakes): array
    {
        $rides = [];
        foreach ($lakes as $lake) {
            foreach ([...$lake->laps, ...$lake->leftOut] as $lap) {
                foreach ($lap->drawn->found->rides as $ride) {
                    $rides[$ride->id->asString()] = $ride;
                }
            }
        }
        usort($rides, static fn (Activity $a, Activity $b): int => $a->startedAt <=> $b->startedAt);

        return $rides;
    }

    private static function sourceOf(ShownTrip|ShownTrail|ShownLake $shown): SiteSource
    {
        if ($shown instanceof ShownLake) {
            return new SiteSource(self::ridesOf([$shown]), [], self::placed(array_merge(...array_map(
                static fn (ShownLap $lap): array => $lap->photos,
                $shown->laps,
            ))));
        }
        $activities = $heights = $photos = $placedBy = $onWay = [];
        if ($shown instanceof ShownTrip) {
            foreach ($shown->days as $day) {
                foreach ($day->activities as $activity) {
                    $activities[] = $activity->activity;
                    $heights[$activity->activity->id->asString()] = $activity->heights;
                }
                $photos = [...$photos, ...$day->photos];
                foreach ($day->photos as $photo) {
                    $placedBy[$photo->photo->id->asString()] = $photo->placedBy;
                    $onWay[$photo->photo->id->asString()] = $photo->onWay;
                }
            }
        } else {
            foreach ($shown->outings as $outing) {
                $activities[] = $outing->activity;
                $photos = [...$photos, ...$outing->photos];
                foreach ($outing->photos as $photo) {
                    $isItsOwn = $photo->photo->position !== null;
                    $placedBy[$photo->photo->id->asString()] = $isItsOwn ? null : $outing->activity->id;
                }
            }
        }

        return new SiteSource(
            $activities,
            $heights,
            self::placed($photos),
            array_filter($placedBy),
            array_filter($onWay),
        );
    }

    /**
     * @param list<ShownPhoto|TrailPhoto> $shown
     * @return array<string, Photo> by id, without those there is no picture of
     */
    private static function placed(array $shown): array
    {
        $photos = [];
        foreach ($shown as $photo) {
            if ($photo->photo->thumbnail !== null) {
                $photos[$photo->photo->id->asString()] = $photo->photo->placedAt($photo->place);
            }
        }

        return $photos;
    }
}
