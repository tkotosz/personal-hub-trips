<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FileNotForUs;
use App\Domain\Files;

/** The files of the hub in memory: for the tests. */
final class InMemoryFiles implements Files
{
    /** @var array<string, string> bytes by file */
    public array $files = [];
    /** @var list<string> those of other services */
    public array $notForUs = [];

    public function read(string $file): ?string
    {
        if (in_array($file, $this->notForUs, true)) {
            throw new FileNotForUs();
        }

        return $this->files[$file] ?? null;
    }
}
