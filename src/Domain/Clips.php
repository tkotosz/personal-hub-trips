<?php

declare(strict_types=1);

namespace App\Domain;

/** The clips of videos in the hub's files. They are large: read part by part while they are sent on, never at once. */
interface Clips
{
    /**
     * @param ?ClipRange $range null: all of it
     * @param bool $withBytes false: only how large it is
     * @return ClipPart|PastItsEnd|null null when there is no such file
     * @throws FileNotForUs
     * @throws SourceUnavailable
     */
    public function open(string $file, ?ClipRange $range, bool $withBytes): ClipPart|PastItsEnd|null;
}
