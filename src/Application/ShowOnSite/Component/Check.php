<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\FindAdventure;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\Checked;
use App\Application\ShowOnSite\Data\NamedSource;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchAdventure;
use App\Domain\Site;
use App\Domain\SitePages;
use App\Domain\Slug;
use App\Domain\TrailSource;
use App\Domain\Trip;
use Psr\Clock\ClockInterface;

/** Before anything changes: whether it can be on the site, at this address, and who made the trail. */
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
        if ($adventure instanceof Lake && !$adventure->hasPage) {
            return new InvalidValue('id', 'NO_PAGE', 'This lake has no page of its own: only the list shows its laps.');
        }
        $slug = $command->slug === null ? null : Slug::from($command->slug);
        if ($slug instanceof InvalidValue) {
            return $slug;
        }
        $id = AdventureId::of($adventure);
        $source = match ($id->kind) {
            AdventureKind::Trail => $this->sourceOf($id, $command->source),
            AdventureKind::Trip, AdventureKind::Lake => null,
        };
        if ($source instanceof InvalidValue) {
            return $source;
        }
        $page = $this->pages->of($id);
        // of a trail its way is there also while nothing was done of it, and what is on the site stays on
        $first = $page === null && $adventure instanceof Trip ? $adventure->period->first() : null;
        if ($first?->isLongOver($adventure->zone, $this->clock->now()) === false) {
            return PutOn::nothing($id->kind);
        }
        // what is written about a lake and its laps is written for visitors
        $withNotes = $command->withNotes || $adventure instanceof Lake;

        return $slug === null || $this->pages->isFree($slug, $id)
            ? new Checked($id, $slug, $withNotes, $source, $command->photos ?? [], $page)
            : PutOn::taken();
    }

    private function sourceOf(AdventureId $trail, ?NamedSource $named): TrailSource|InvalidValue
    {
        return $named === null
            ? $this->pages->sourceOf($trail) ?? new InvalidValue(
                'source',
                'SOURCE_NEEDED',
                'A trail is on the site only with the one who made it named: their name and their website.',
            )
            : TrailSource::from($named->name, $named->url);
    }
}
