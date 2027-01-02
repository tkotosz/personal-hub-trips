<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\NoSuchTrip;
use App\Domain\Plan\TripPlan;
use App\Domain\Plan\TripPlans;
use App\Domain\Trip;
use App\Domain\Uuid;
use Turnout\Pipeline\DomainError;

/** What the owner planned, in the tables of `StoredPlan` and in `days_off`. */
final readonly class PostgresTripPlans implements TripPlans
{
    public function __construct(private Database $database, private PostgresTrips $trips)
    {
    }

    public function inYear(int $year): array
    {
        return StoredPlan::trips($this->database, 'first_day <= :last AND last_day >= :first', [
            'first' => sprintf('%04d-01-01', $year),
            'last' => sprintf('%04d-12-31', $year),
        ]);
    }

    public function planned(): array
    {
        $planned = [];
        foreach ($this->database->rows('SELECT trip FROM trip_plans') as $row) {
            $planned[$row->text('trip')] = true;
        }

        return $planned;
    }

    public function onTrails(): array
    {
        $onTrails = [];
        $where = "CAST(plan AS jsonb) ->> 'trailId' IS NOT NULL";
        foreach (StoredPlan::trips($this->database, $where, []) as $planned) {
            if ($planned->trailId() !== null) {
                $onTrails[$planned->trailId()][] = $planned;
            }
        }

        return $onTrails;
    }

    public function planOf(Uuid $trip): TripPlan
    {
        return StoredPlan::of($this->database, $trip);
    }

    public function changePlan(Uuid $trip, callable $change): Trip|DomainError
    {
        return $this->database->atOnce(function () use ($trip, $change): Trip|DomainError {
            $locked = $this->trips->locked($trip);
            if ($locked === null) {
                return new NoSuchTrip();
            }
            $before = StoredPlan::of($this->database, $trip);
            $plan = $change($locked, $before);
            if (!$plan instanceof TripPlan) {
                return $plan;
            }
            StoredPlan::write($this->database, $trip, $plan, $before);
            // guests of a shared trip see its plan
            $this->database->run(
                'UPDATE trip_shares SET state = state + 1 WHERE trip = :trip',
                ['trip' => $trip->asString()],
            );

            return $locked;
        });
    }

    public function pictures(Uuid $trip): array
    {
        $pictures = [];
        $sql = 'SELECT name, webp FROM trip_plan_pictures WHERE trip = :trip';
        foreach ($this->database->rows($sql, ['trip' => $trip->asString()]) as $row) {
            $pictures[$row->text('name')] = $row->text('webp');
        }

        return $pictures;
    }

    public function daysOffIn(int $year): ?int
    {
        $row = $this->database->rows('SELECT allowance FROM days_off WHERE year = :year', ['year' => $year])[0] ?? null;

        return $row?->number('allowance');
    }

    public function allowDaysOff(int $year, int $days): void
    {
        $this->database->run(
            'INSERT INTO days_off (year, allowance) VALUES (:year, :days)'
            . ' ON CONFLICT (year) DO UPDATE SET allowance = EXCLUDED.allowance',
            ['year' => $year, 'days' => $days],
        );
    }
}
