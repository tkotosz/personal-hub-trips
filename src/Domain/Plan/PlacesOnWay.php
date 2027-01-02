<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\InvalidValue;

/**
 * The places of a GPX file, with where on the way they are.
 *
 * @phpstan-import-type Point from PlanRoute
 * @phpstan-import-type Elsewhere from PlanRoute
 */
final readonly class PlacesOnWay
{
    /**
     * @param list<Point> $points the first one along the way first
     * @param list<Elsewhere> $elsewhere those that are not on the way
     * @param list<?int> $alongMeters of each place in the order of the file; null for one that is not on the way
     */
    private function __construct(public array $points, public array $elsewhere, public array $alongMeters)
    {
    }

    /** @param list<GpxPlace> $places in the order of the file */
    public static function of(array $places, MeasuredWay $way): self|InvalidValue
    {
        $onIt = array_values(array_filter($places, static fn (GpxPlace $place): bool => !$place->isElsewhere));
        $passes = $way->places(array_map(static fn (GpxPlace $place): array => $place->leftFor(), $onIt));
        $points = $elsewhere = $alongMeters = [];
        foreach ($places as $place) {
            $pass = $place->isElsewhere ? null : $passes[count($points)];
            $alongMeters[] = $pass === null ? null : (int) round($pass['along']);
            if ($pass === null) {
                $elsewhere[] = [
                    'name' => $place->name,
                    'latitude' => $place->latitude,
                    'longitude' => $place->longitude,
                ];
                continue;
            }
            $points[] = [
                'alongMeters' => (int) round($pass['along']),
                'kind' => $place->kind->inPlan(),
                'name' => $place->name === '' ? ucfirst($place->kind->value) : $place->name,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                'offMeters' => (int) round($place->metersFromTurnoff() ?? $pass['away']),
                'opening' => $place->opening,
                'note' => $place->note,
                'url' => $place->url,
            ];
        }

        // by the same rules as what is given for a plan: guests see it too
        $read = Given::from(
            ['points' => $points, 'elsewhere' => $elsewhere],
            static fn (Given $given): self => new self(
                PlanRoute::points($given),
                $given->each('elsewhere', PlanRoute::elsewhere(...)),
                $alongMeters,
            ),
        );
        if ($read instanceof self) {
            return $read;
        }
        $mistake = $read->all[0];
        [$list, $at] = [$mistake->path[0] ?? '', (int) ($mistake->path[1] ?? -1)];
        $name = ($list === 'points' ? $points : $elsewhere)[$at]['name'] ?? null;
        $field = $mistake->path[2] ?? '';

        return new InvalidValue('fileId', 'PLACE', $name === null
            ? "Its places: {$mistake->message}"
            : "Its place \"$name\", $field: {$mistake->message}");
    }
}
