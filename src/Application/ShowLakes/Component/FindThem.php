<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Component;

use App\Application\ShowLakes\Data\FoundLakes;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\NoSuchLake;
use App\Domain\SiteLakes;
use App\Domain\SitePages;
use App\Domain\Uuid;

final readonly class FindThem
{
    public function __construct(private Lakes $lakes, private SiteLakes $list, private SitePages $pages)
    {
    }

    public function __invoke(LakesQuery $query): FoundLakes|NoSuchLake
    {
        // read first: a change of a lake in between then makes a copy for others too old, never too new
        $pages = $this->pages->all();
        $lakes = $query->lakeId === null ? $this->lakes->all() : $this->one($query->lakeId);

        return $lakes instanceof NoSuchLake
            ? $lakes
            : new FoundLakes($query, $this->list->settings(), $lakes, $pages);
    }

    /** @return list<Lake>|NoSuchLake */
    private function one(string $id): array|NoSuchLake
    {
        $id = Uuid::from($id);
        $lake = $id instanceof Uuid ? $this->lakes->of($id) : null;

        return $lake === null ? new NoSuchLake() : [$lake];
    }
}
