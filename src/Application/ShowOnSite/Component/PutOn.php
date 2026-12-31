<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\FindTrail;
use App\Application\FindTrip;
use App\Application\ShowOnSite\Data\AdventureToPutOn;
use App\Application\SiteCopies;
use App\Application\SlugFor;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\Trail;
use App\Domain\Trip;
use Psr\Clock\ClockInterface;

final readonly class PutOn
{
    public function __construct(
        private SitePages $pages,
        private SlugFor $slug,
        private FindTrip $trips,
        private FindTrail $trails,
        private SiteCopies $copies,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventureToPutOn $command): SitePage|InvalidValue|NoSuchTrip|NoSuchTrail
    {
        $id = $command->checked->adventure;
        $before = $this->pages->of($id);
        $page = new SitePage(
            $id,
            $command->checked->slug ?? $this->slug->of($command->shown),
            $command->checked->withNotes,
            $before->publishedAt ?? $this->clock->now(),
            $before->key ?? $this->pages->nextKey(),
        );
        // first, so nothing changed when the address was given to another in the meantime
        if (!$this->pages->keep($page)) {
            return self::taken();
        }
        $changed = $id->isTrail
            ? $this->trails->change($id->asString(), static fn (Trail $trail): Trail => $trail->withPhotosSettled())
            : $this->trips->change($id->asString(), static fn (Trip $trip): Trip => $trip->withPhotosSettled());
        if ($changed instanceof NoSuchTrip || $changed instanceof NoSuchTrail) {
            return $changed;
        }
        $this->copies->publish($command->shown, null);

        return $page;
    }

    public static function taken(): InvalidValue
    {
        return new InvalidValue('slug', 'SLUG_TAKEN', 'Another trip or trail has or had this address.');
    }
}
