<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\FindAdventure;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\Checked;
use App\Domain\AdventureId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchAdventure;
use App\Domain\Site;
use App\Domain\SitePages;
use App\Domain\Slug;
use App\Domain\Trip;
use Psr\Clock\ClockInterface;

/** Before any service is asked: whether it can be on the site, at this address. */
final readonly class Check
{
    public function __construct(
        private Site $site,
        private FindAdventure $find,
        private SitePages $pages,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventureToShow $command): Checked|InvalidValue|NoSuchAdventure
    {
        if (!$this->site->isThere()) {
            return new InvalidValue('id', 'NO_SITE', 'This hub has no public site: SITE_BASE_URL is not set.');
        }
        $adventure = $this->find->by($command->id);
        if ($adventure instanceof NoSuchAdventure) {
            return $adventure;
        }
        $slug = $command->slug === null ? null : Slug::from($command->slug);
        if ($slug instanceof InvalidValue) {
            return $slug;
        }
        // of a trail its way is there also while nothing was done of it
        $first = $adventure instanceof Trip ? $adventure->period->first() : null;
        if ($first?->isLongOver($adventure->zone, $this->clock->now()) === false) {
            return new InvalidValue(
                'id',
                'NOTHING_TO_SHOW',
                'A day is on the site once it has been over for 24 hours: this trip has none yet.',
            );
        }
        $id = AdventureId::of($adventure);

        return $slug === null || $this->pages->isFree($slug, $id)
            ? new Checked($id, $slug, $command->withNotes)
            : PutOn::taken();
    }
}
