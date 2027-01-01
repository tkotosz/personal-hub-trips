<?php

declare(strict_types=1);

namespace App\Application\FillPlan\Data;

final readonly class PlanToFill
{
    /**
     * @param mixed $document as it was given
     * @param ?string $trip the trip to fill; null: the document makes one
     * @param bool $again whether one that is planned already is changed
     */
    public function __construct(public mixed $document, public ?string $trip, public bool $again)
    {
    }
}
