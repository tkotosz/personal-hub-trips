<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Lake;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Trail;
use App\Domain\Trails;
use App\Domain\Trip;
use App\Domain\Trips;
use Psr\Clock\ClockInterface;

/**
 * Makes the copies visitors of the owner's site get. Always from the trip or the trail as it is at that moment, so
 * nothing the owner took away is in one, however old is what the services said.
 */
final readonly class SiteCopies
{
    public function __construct(
        private SitePages $pages,
        private Trips $trips,
        private Trails $trails,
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
        return $this->pages->keep($page, function (SitePage $page, SiteSource $source): ?PublicCopy {
            $adventure = $this->read($page->adventure);

            return $adventure === null ? null : $this->copy($adventure, $page, $source);
        });
    }

    /**
     * With what the services just said.
     *
     * @param ?int $askedIn the state its page was in before they were asked (`SitePages::publish()`)
     */
    public function publish(ShownTrip|ShownTrail $shown, ?int $askedIn): void
    {
        $id = AdventureId::of($shown instanceof ShownTrip ? $shown->trip : $shown->trail);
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
     * At once with a change of the owner's, without asking any service: what was taken away is gone. Of a lake: from
     * its page and from the list.
     */
    public function follow(Trip|Trail|Lake $changed): void
    {
        if ($changed instanceof Lake) {
            // nothing of a lake is on the site yet
            return;
        }
        $this->pages->rebuild(
            AdventureId::of($changed),
            fn (SitePage $page, SiteSource $source): ?PublicCopy => $this->copy($changed, $page, $source),
        );
    }

    /** The list of the lakes, with the removal of one of them. */
    public function followRemoval(): void
    {
        // it is not on the site yet
    }

    /** Whether visitors would find nothing yet. Of a trail its way is there also while nothing was done of it. */
    public function isEmpty(ShownTrip|ShownTrail $shown, SitePage $page): bool
    {
        return $shown instanceof ShownTrip
            && SiteTripCopy::of($shown->trip, $page, self::sourceOf($shown), $this->clock->now()) === null;
    }

    private function read(AdventureId $id): Trip|Trail|null
    {
        return match ($id->kind) {
            AdventureKind::Trip => $this->trips->of($id->id),
            AdventureKind::Trail => $this->trails->of($id->id),
            // no lake has a page on the site yet
            AdventureKind::Lake => null,
        };
    }

    private function copy(Trip|Trail $adventure, SitePage $page, SiteSource $source): ?PublicCopy
    {
        $now = $this->clock->now();
        if ($adventure instanceof Trip) {
            return SiteTripCopy::of($adventure, $page, $source, $now);
        }
        $line = $this->trails->line($adventure->id);

        return $line === null ? null : SiteTrailCopy::of($adventure, $line, $page, $source, $now);
    }

    private static function sourceOf(ShownTrip|ShownTrail $shown): SiteSource
    {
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
