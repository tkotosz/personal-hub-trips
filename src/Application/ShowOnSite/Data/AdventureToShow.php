<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

final readonly class AdventureToShow
{
    /**
     * @param string $id of a trip, a trail or a lake
     * @param ?string $slug null: the one it has or had, else one made from its name
     * @param ?NamedSource $source who made the trail; null: the one last named. Of a trip and a lake it says nothing
     * @param ?list<string> $photos those its page shows the owner now; null: they saw none
     */
    public function __construct(
        public string $id,
        public ?string $slug,
        public bool $withNotes,
        public ?NamedSource $source,
        public ?array $photos,
    ) {
    }
}
