<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Data;

use App\Domain\Lake;
use App\Domain\SiteLakeList;
use App\Domain\SitePage;

final readonly class FoundLakes
{
    /**
     * @param list<Lake> $lakes the longest loop first
     * @param array<string, SitePage> $pages those on the owner's site, by id, as they were before the lakes were read
     */
    public function __construct(
        public LakesQuery $query,
        public SiteLakeList $list,
        public array $lakes,
        public array $pages,
    ) {
    }

    /** @param list<Lake> $lakes the same, as they are now */
    public function with(array $lakes): self
    {
        return new self($this->query, $this->list, $lakes, $this->pages);
    }
}
