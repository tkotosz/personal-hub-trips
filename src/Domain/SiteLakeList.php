<?php

declare(strict_types=1);

namespace App\Domain;

/** How the list of the lakes is called, and whether it is on the owner's site. */
final readonly class SiteLakeList
{
    public function __construct(public Name $title, public Words $text, public bool $isOn)
    {
    }
}
