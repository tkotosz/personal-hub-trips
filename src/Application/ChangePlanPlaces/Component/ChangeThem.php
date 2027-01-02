<?php

declare(strict_types=1);

namespace App\Application\ChangePlanPlaces\Component;

use App\Application\ChangePlanPlaces\Data\PlacesToChange;
use App\Application\FindPlan;
use App\Domain\Files;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\DrawnWay;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlaceChanges;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\PlannedGpx;
use App\Domain\Plan\TripPlan;
use App\Domain\TrailFiles;
use App\Domain\Trip;

/** The places are in the GPX file of the way and nowhere else: it gets a new file, and the day is drawn from that. */
final readonly class ChangeThem
{
    public function __construct(
        private FindPlan $find,
        private Files $files,
        private TrailFiles $ways,
        private PlannedGpx $gpx,
    ) {
    }

    public function __invoke(PlacesToChange $command): Trip|PlanMistakes|NoSuchTrip
    {
        // read and changed once, before the trip is locked; then it is still the same version of the day
        $made = null;

        return $this->find->changeAsGiven(
            $command->trip,
            function (Trip $trip, TripPlan $plan, GivenFiles $files) use ($command, &$made): TripPlan|PlanMistakes {
                $wrong = FindPlan::noSuchDay($trip, $command->number);
                $day = $plan->day($command->number);
                if ($wrong !== null || $day->version !== $command->version) {
                    return $wrong ?? PlanMistakes::changedMeanwhile($day->version);
                }
                if (!$command->way->isIn($day)) {
                    return $command->way->notFound();
                }
                $route = $command->way->routeOf($day);
                if ($route === null || $route['fileId'] === null || $route['elsewhere'] === null) {
                    return PlanMistakes::one([], 'NO_FILE', 'The way is not drawn from a GPX file, which would '
                        . 'have the places: give it one with saveTripPlanDay.');
                }
                $made ??= $this->changed($command->changes, $route['fileId']);
                if ($made instanceof PlanMistakes) {
                    return $made;
                }
                $file = $files->of($route['fileName'] ?? "day-$command->number.gpx", $made['gpx']);
                $drawn = $file instanceof InvalidValue
                    ? PlanMistakes::one([], $file->code, $file->message)
                    : $day->drawn($command->way, $file, $made['renamed']);

                return $drawn instanceof PlanMistakes ? $drawn : $plan->withDay($drawn);
            },
        );
    }

    /**
     * @param array<array-key, mixed> $changes
     * @return array{gpx: string, renamed: array<string, string>}|PlanMistakes
     */
    private function changed(array $changes, string $fileId): array|PlanMistakes
    {
        $gpx = $this->files->read($fileId);
        $places = $gpx === null ? null : $this->gpx->places($gpx);
        $way = $gpx === null ? null : $this->ways->wayIn($gpx);
        if ($gpx === null || !is_array($places) || !$way instanceof DrawnWay) {
            return PlanMistakes::one([], 'NO_FILE', 'The GPX file of the way is no longer there, or can\'t be read.');
        }
        $read = Given::from($changes, static fn (Given $given): PlaceChanges
            => PlaceChanges::read($given, $places, $way));
        if ($read instanceof PlanMistakes) {
            return $read;
        }
        $changed = $this->gpx->with($gpx, $read->all());

        return $changed instanceof InvalidValue
            ? PlanMistakes::one([], $changed->code, $changed->message)
            : ['gpx' => $changed, 'renamed' => $read->renamed];
    }
}
