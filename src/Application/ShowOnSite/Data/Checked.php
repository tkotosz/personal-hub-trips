<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

use App\Domain\AdventureId;
use App\Domain\Slug;

/** What can be put on the site. */
final readonly class Checked
{
    /** @param ?Slug $slug null: the one it has or had, else one made from its name */
    public function __construct(public AdventureId $adventure, public ?Slug $slug, public bool $withNotes)
    {
    }
}
