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
    /** @var array<string, string> of those that were put there, by id */
    public array $paths = [];
    /** @var list<string> those of other services */
    public array $notForUs = [];

    public function read(string $file): ?string
    {
        if (in_array($file, $this->notForUs, true)) {
            throw new FileNotForUs();
        }

        return $this->files[$file] ?? null;
    }

    public function nameOf(string $file): ?string
    {
        return $this->read($file) === null ? null : basename($this->paths[$file] ?? $file);
    }

    public function put(string $path, string $bytes, string $mediaType): ?string
    {
        $id = 'put-' . md5($path);
        $this->files[$id] ??= $bytes;
        $this->paths[$id] = $path;

        return $this->files[$id] === $bytes ? $id : null;
    }
}
