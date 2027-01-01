<?php

declare(strict_types=1);

namespace App\Application\ChoosePlanVersion\Data;

final readonly class VersionToChoose
{
    /** @param int $version counted from 0 */
    public function __construct(public string $trip, public int $number, public int $version)
    {
    }
}
