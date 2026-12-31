<?php

declare(strict_types=1);

namespace App\Infrastructure;

/** What the names of a page's pictures are made with, by chance: 16 bytes, more than anyone can try. */
final readonly class RandomKey
{
    public static function next(): string
    {
        return bin2hex(random_bytes(16));
    }
}
