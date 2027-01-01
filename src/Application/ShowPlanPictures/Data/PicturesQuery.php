<?php

declare(strict_types=1);

namespace App\Application\ShowPlanPictures\Data;

use App\Domain\Uuid;

final readonly class PicturesQuery
{
    public function __construct(public Uuid $trip)
    {
    }
}
