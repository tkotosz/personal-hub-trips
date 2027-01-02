<?php

declare(strict_types=1);

namespace App\Application\MakeGarminFile\Component;

use App\Application\GarminFiles;
use App\Application\MakeGarminFile\Data\GarminFile;
use App\Application\MakeGarminFile\Data\WayFile;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\TripPlans;
use App\Domain\Uuid;

final readonly class MakeIt
{
    public function __construct(private TripPlans $plans, private GarminFiles $files)
    {
    }

    public function __invoke(WayFile $query): GarminFile|NoSuchTrip
    {
        $trip = Uuid::from($query->trip);
        $ways = [];
        foreach ($trip instanceof Uuid ? $this->plans->planOf($trip)->days : [] as $day) {
            $ways = [...$ways, ...$day->ways()];
        }
        $gpx = in_array($query->fileId, array_column($ways, 'fileId'), true)
            ? $this->files->of($query->fileId)
            : null;

        return $gpx === null ? new NoSuchTrip() : new GarminFile($gpx);
    }
}
