<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ShareAddress;

/** A new address for a shared trip, by chance: 16 bytes, more than anyone can try. */
final readonly class RandomAddress
{
    public static function next(): ShareAddress
    {
        return ShareAddress::fromTrusted(rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='));
    }
}
