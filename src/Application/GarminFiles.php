<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Files;
use App\Domain\InvalidValue;
use App\Domain\Plan\PlannedGpx;

/** GPX files of the hub as Garmin needs them. */
final readonly class GarminFiles
{
    public function __construct(private Files $files, private PlannedGpx $gpx)
    {
    }

    /** @return ?string null when there is no such file */
    public function of(string $file): ?string
    {
        $gpx = $this->files->read($file);
        $made = $gpx === null ? null : $this->gpx->forGarmin($gpx);

        return $made instanceof InvalidValue ? null : $made;
    }
}
