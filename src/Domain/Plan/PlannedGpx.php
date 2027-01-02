<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\InvalidValue;

/** The text of a GPX file with a planned way: what its places are, and the file with them changed. */
interface PlannedGpx
{
    /** @return list<GpxPlace>|InvalidValue in the order of the file */
    public function places(string $gpx): array|InvalidValue;

    /**
     * The file with these places and no others, in this order. Everything else in it stays.
     *
     * @param list<array{place: GpxPlace, was: ?int}> $places with the index each has in the file now, null for a new
     *     one
     */
    public function with(string $gpx, array $places): string|InvalidValue;

    /** For Garmin Connect, which leaves out every place that is not exactly on the track. */
    public function forGarmin(string $gpx): string|InvalidValue;
}
