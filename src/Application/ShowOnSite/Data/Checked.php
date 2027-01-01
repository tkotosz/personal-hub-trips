<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

use App\Domain\AdventureId;
use App\Domain\SitePage;
use App\Domain\Slug;
use App\Domain\TrailSource;

/** What can be put on the site, or shown there in another way. */
final readonly class Checked
{
    /**
     * @param ?Slug $slug null: the one it has or had, else one made from its name
     * @param ?TrailSource $source who made the trail; null for a trip and a lake
     * @param list<string> $photos those the owner saw
     * @param ?SitePage $page null while it is not on the site
     */
    public function __construct(
        public AdventureId $adventure,
        public ?Slug $slug,
        public bool $withNotes,
        public ?TrailSource $source,
        public array $photos,
        public ?SitePage $page,
    ) {
    }

    public function keptAs(SitePage $page): self
    {
        return new self($this->adventure, $this->slug, $this->withNotes, $this->source, $this->photos, $page);
    }
}
