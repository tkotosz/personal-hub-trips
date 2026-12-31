<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

final readonly class AdventureToShow
{
    /**
     * @param string $id of a trip or a trail
     * @param ?string $slug null: the one it has or had, else one made from its name
     */
    public function __construct(public string $id, public ?string $slug, public bool $withNotes)
    {
    }
}
