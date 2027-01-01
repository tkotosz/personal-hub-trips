<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\PreviewMaker;

/** Says what a preview would be made of: for the tests. */
final readonly class InMemoryPreviewMaker implements PreviewMaker
{
    public const string UNREADABLE = 'no picture';

    public function make(string $picture): ?string
    {
        return $picture === self::UNREADABLE ? null : "preview of $picture";
    }
}
