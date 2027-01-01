<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\FindTrail;
use App\Application\ShowTrail\Data\FoundTrail;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Domain\AdventureId;
use App\Domain\NoSuchTrail;
use App\Domain\SitePages;
use App\Domain\Trails;
use App\Domain\Uuid;

final readonly class FindIt
{
    public function __construct(private FindTrail $find, private Trails $trails, private SitePages $pages)
    {
    }

    public function __invoke(TrailQuery $query): FoundTrail|NoSuchTrail
    {
        // read first: a change of the trail in between then makes a copy for others too old, never too new
        $id = Uuid::from($query->id);
        $page = $id instanceof Uuid ? $this->pages->of(AdventureId::trail($id)) : null;
        $source = $id instanceof Uuid ? $this->pages->sourceOf(AdventureId::trail($id)) : null;
        $trail = $this->find->by($query->id);
        $line = $trail instanceof NoSuchTrail ? null : $this->trails->line($trail->id);

        // it may have been removed in between
        return $trail instanceof NoSuchTrail || $line === null
            ? new NoSuchTrail()
            : new FoundTrail($trail, $line, $page, $source, $query->photosSeen);
    }
}
