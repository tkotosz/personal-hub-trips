<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Pictures;

/** The large pictures in memory: for the tests. */
final class InMemoryPictures implements Pictures
{
    /** @var array<string, string> bytes by file */
    public array $files = [];

    public function read(string $file): ?string
    {
        return $this->files[$file] ?? null;
    }
}
