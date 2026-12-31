<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Files;

/** The files of the hub in memory: for the tests. */
final class InMemoryFiles implements Files
{
    /** @var array<string, string> bytes by file */
    public array $files = [];

    public function read(string $file): ?string
    {
        return $this->files[$file] ?? null;
    }
}
