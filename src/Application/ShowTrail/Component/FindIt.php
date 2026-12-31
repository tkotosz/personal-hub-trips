<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\FindTrail;
use App\Application\ShowTrail\Data\FoundTrail;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Domain\NoSuchTrail;
use App\Domain\Trails;

final readonly class FindIt
{
    public function __construct(private FindTrail $find, private Trails $trails)
    {
    }

    public function __invoke(TrailQuery $query): FoundTrail|NoSuchTrail
    {
        $trail = $this->find->by($query->id);
        $line = $trail instanceof NoSuchTrail ? null : $this->trails->line($trail->id);

        // it may have been removed in between
        return $trail instanceof NoSuchTrail || $line === null ? new NoSuchTrail() : new FoundTrail($trail, $line);
    }
}
