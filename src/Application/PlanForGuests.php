<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureState;
use App\Domain\Files;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\TripPlans;
use App\Domain\Share;
use App\Domain\SourceUnavailable;

/** What guests of a shared trip get of its plan: as long as the trip isn't over, and after that while nothing was done. */
final readonly class PlanForGuests
{
    public function __construct(private TripPlans $plans, private YearTrips $trips, private Files $files)
    {
    }

    public function of(ShownTrip $shown, Share $share): ?GuestPlan
    {
        $trip = $shown->trip;
        $plan = $this->plans->planOf($trip->id);
        if ($plan->isNew) {
            return null;
        }
        $planned = $this->trips->of([PlannedTrip::of($trip, $plan)])[0];
        $isDone = array_any($shown->days, static fn (ShownDay $day): bool => $day->activities !== []);
        if ($planned->state === AdventureState::Finished && $isDone) {
            return null;
        }

        return GuestPlan::of(
            new ShownPlan($planned, $plan),
            $share,
            array_values(array_filter(array_column($plan->head->fields['files'], 'fileId'), $this->isGpx(...))),
            $this->plans->pictures($trip->id),
        );
    }

    /** A plan also has files that are only the owner's, such as an older plan: in doubt it is one of those. */
    private function isGpx(string $file): bool
    {
        try {
            return str_ends_with(strtolower($this->files->nameOf($file) ?? ''), '.gpx');
        } catch (SourceUnavailable) {
            return false;
        }
    }
}
