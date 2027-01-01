<?php

declare(strict_types=1);

namespace App\Application\SaveLakeList\Data;

final readonly class LakeListToSave
{
    /** @param ?string $text its second line; null or empty: none */
    public function __construct(public string $title, public ?string $text, public bool $isOnSite)
    {
    }
}
