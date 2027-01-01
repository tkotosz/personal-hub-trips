<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\ClipPart;
use App\Domain\ClipRange;
use App\Domain\Clips;
use App\Domain\PastItsEnd;

/** The clips of the hub in memory: for the tests. */
final class InMemoryClips implements Clips
{
    /** @var array<string, string> bytes by file */
    public array $clips = [];

    public function open(string $file, ?ClipRange $range, bool $withBytes): ClipPart|PastItsEnd|null
    {
        $clip = $this->clips[$file] ?? null;
        if ($clip === null) {
            return null;
        }
        $size = strlen($clip);
        $within = $range === null ? [0, $size - 1] : $range->within($size);
        if ($within === null) {
            return new PastItsEnd($size);
        }
        [$first, $last] = $within;
        $bytes = substr($clip, $first, $last - $first + 1);

        return new ClipPart($range === null ? null : $first, strlen($bytes), $size, $withBytes ? [$bytes] : []);
    }
}
