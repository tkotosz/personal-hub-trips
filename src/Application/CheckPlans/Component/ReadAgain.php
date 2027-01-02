<?php

declare(strict_types=1);

namespace App\Application\CheckPlans\Component;

use App\Application\CheckPlans\Data\CheckedPlans;
use App\Application\CheckPlans\Data\PlansToCheck;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Plan\PlanRoute;
use App\Domain\Plan\TripPlans;
use App\Domain\TrailFiles;
use App\Domain\Trips;

/** @phpstan-import-type Route from PlanRoute */
final readonly class ReadAgain
{
    public function __construct(private Trips $trips, private TripPlans $plans, private TrailFiles $files)
    {
    }

    public function __invoke(PlansToCheck $query): CheckedPlans
    {
        $same = $without = 0;
        $different = [];
        foreach ($this->trips->all() as $trip) {
            foreach ($this->plans->planOf($trip->id)->days as $day) {
                foreach ($day->ways() as $i => $route) {
                    if ($route['fileId'] === null || $route['elsewhere'] === null) {
                        $without += $route['line'] === '' ? 0 : 1;
                        continue;
                    }
                    $what = $this->differenceOf($route, $route['fileId']);
                    if ($what === null) {
                        $same++;
                        continue;
                    }
                    $different[] = [
                        'trip' => $trip->id->asString(),
                        'day' => $day->number,
                        'way' => $i,
                        'what' => $what,
                    ];
                }
            }
        }

        return new CheckedPlans($same, $different, $without);
    }

    /** @param Route $route */
    private function differenceOf(array $route, string $fileId): ?string
    {
        $way = $this->files->way(HubId::fromTrusted($fileId));
        if ($way instanceof InvalidValue) {
            return "the file: $way->message";
        }
        $inFile = [
            'line' => $way->line,
            'alongMeters' => $way->alongMeters,
            'heights' => $way->heights,
            'points' => $way->places?->points,
            'elsewhere' => $way->places?->elsewhere,
        ];
        $different = array_filter(
            array_keys($inFile),
            static fn (string $field): bool => $route[$field] !== $inFile[$field],
        );

        return $different === [] ? null : implode(', ', $different);
    }
}
