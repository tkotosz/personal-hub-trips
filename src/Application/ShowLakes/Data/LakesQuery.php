<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Data;

final readonly class LakesQuery
{
    /**
     * @param ?string $lakeId null: all of them
     * @param bool $withPhotos whether the photos the owner chose are asked for
     * @param bool $withPhotoCounts whether it is asked how many were taken on each lap
     */
    public function __construct(public ?string $lakeId, public bool $withPhotos, public bool $withPhotoCounts)
    {
    }
}
