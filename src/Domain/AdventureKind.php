<?php

declare(strict_types=1);

namespace App\Domain;

/** What can be on the owner's site at an address of its own. */
enum AdventureKind: string
{
    case Trip = 'TRIP';
    case Trail = 'TRAIL';
    case Lake = 'LAKE';
}
