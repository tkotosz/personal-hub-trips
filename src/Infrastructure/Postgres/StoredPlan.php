<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Day;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\PlanSums;
use App\Domain\Plan\PublicPlan;
use App\Domain\Plan\TripPlan;
use App\Domain\TimeZone;
use App\Domain\Uuid;

use function Safe\json_encode;

/** What is planned for trips, in the tables `trip_plans`, `trip_plan_days`, `trip_plan_pictures` and `site_plans`. */
final readonly class StoredPlan
{
    private function __construct()
    {
    }

    public static function of(Database $database, Uuid $trip): TripPlan
    {
        $id = ['id' => $trip->asString()];
        $plan = $database->rows('SELECT plan FROM trip_plans WHERE trip = :id', $id)[0] ?? null;
        if ($plan === null) {
            return TripPlan::none();
        }
        $days = [];
        $sql = 'SELECT number, version, day FROM trip_plan_days WHERE trip = :id ORDER BY number';
        foreach ($database->rows($sql, $id) as $row) {
            $number = $row->number('number');
            $days[$number] = PlanDay::fromStore($number, $row->number('version'), $row->byName('day'));
        }

        return new TripPlan(PlanHead::fromStore($plan->byName('plan')), $days);
    }

    /**
     * Those with a day in these, without the documents of their days.
     *
     * @param array<string, string> $values
     * @return list<PlannedTrip> the first one first
     */
    public static function trips(Database $database, string $where, array $values): array
    {
        $days = [];
        $rows = $database->rows(
            'SELECT days.trip, is_ride, distance_meters, climb_meters, outline FROM trip_plan_days AS days'
            . " JOIN trips ON trips.id = days.trip JOIN trip_plans ON trip_plans.trip = trips.id WHERE $where"
            // not those the trip no longer has
            . ' AND days.number <= CAST(last_day AS date) - CAST(first_day AS date) + 1 ORDER BY days.number',
            $values,
        );
        foreach ($rows as $row) {
            $days[$row->text('trip')][] = new PlanSums(
                $row->number('is_ride') === 1,
                $row->number('distance_meters'),
                $row->number('climb_meters'),
                $row->textOrNull('outline'),
            );
        }

        return array_map(static fn (Row $row): PlannedTrip => new PlannedTrip(
            Uuid::fromTrusted($row->text('id')),
            Name::fromTrusted($row->text('name')),
            Period::fromTrusted(Day::fromTrusted($row->text('first_day')), Day::fromTrusted($row->text('last_day'))),
            TimeZone::fromTrusted($row->text('time_zone')),
            $row->textOrNull('plan') === null ? null : PlanHead::fromStore($row->byName('plan')),
            $days[$row->text('id')] ?? [],
        ), $database->rows(
            'SELECT id, name, first_day, last_day, time_zone, plan FROM trips LEFT JOIN trip_plans ON trip = id'
            . " WHERE $where ORDER BY first_day, created_at, id",
            $values,
        ));
    }

    /** @param ?TripPlan $before what is kept already: the days that are the same are not written again */
    public static function write(Database $database, Uuid $trip, TripPlan $plan, ?TripPlan $before = null): void
    {
        $id = $trip->asString();
        $database->run(
            'INSERT INTO trip_plans (trip, plan) VALUES (:trip, :plan)'
            . ' ON CONFLICT (trip) DO UPDATE SET plan = EXCLUDED.plan',
            ['trip' => $id, 'plan' => json_encode($plan->head->fields)],
        );
        foreach ($plan->days as $number => $day) {
            if ($day !== ($before->days[$number] ?? null)) {
                self::writeDay($database, $id, $day);
            }
        }
        $database->run(
            'DELETE FROM trip_plan_pictures WHERE trip = :trip'
            . ' AND name NOT IN (SELECT jsonb_array_elements_text(CAST(:shown AS jsonb)))',
            ['trip' => $id, 'shown' => json_encode(array_merge(
                ...array_map(static fn (PlanDay $day): array => $day->pictures(), array_values($plan->days)),
            ))],
        );
        self::follow($database, $trip);
    }

    /** What the owner's site says of the trip is as the trip and its plan are now. */
    public static function follow(Database $database, Uuid $trip): void
    {
        $id = $trip->asString();
        $planned = self::trips($database, 'trips.id = :id', ['id' => $id])[0] ?? null;
        $public = $planned === null ? null : PublicPlan::of($planned);
        $database->run('DELETE FROM site_plans WHERE trip = :trip', ['trip' => $id]);
        if ($public !== null) {
            $database->run(
                'INSERT INTO site_plans (trip, name, summary, month, distance_meters, begins_at)'
                . ' VALUES (:trip, :name, :summary, :month, :distance_meters, :begins_at)',
                [
                    'trip' => $id,
                    'name' => $public->name,
                    'summary' => $public->summary,
                    'month' => $public->month,
                    'distance_meters' => $public->distanceMeters,
                    'begins_at' => Times::write($public->beginsAt),
                ],
            );
        }
    }

    private static function writeDay(Database $database, string $trip, PlanDay $day): void
    {
        $sums = $day->sums();
        $database->run(
            'INSERT INTO trip_plan_days'
            . ' (trip, number, version, day, is_ride, distance_meters, climb_meters, outline)'
            . ' VALUES (:trip, :number, :version, :day, :is_ride, :distance_meters, :climb_meters, :outline)'
            . ' ON CONFLICT (trip, number) DO UPDATE SET version = EXCLUDED.version, day = EXCLUDED.day,'
            . ' is_ride = EXCLUDED.is_ride, distance_meters = EXCLUDED.distance_meters,'
            . ' climb_meters = EXCLUDED.climb_meters, outline = EXCLUDED.outline',
            [
                'trip' => $trip,
                'number' => $day->number,
                'version' => $day->version,
                'day' => json_encode($day->fields),
                'is_ride' => $sums->isRide ? 1 : 0,
                'distance_meters' => $sums->meters,
                'climb_meters' => $sums->climbMeters,
                'outline' => $sums->outline,
            ],
        );
        foreach ($day->newPictures as $name => $webp) {
            $database->run(
                'INSERT INTO trip_plan_pictures (trip, name, webp) VALUES (:trip, :name, :webp)'
                . ' ON CONFLICT DO NOTHING',
                ['trip' => $trip, 'name' => $name, 'webp' => $webp],
            );
        }
    }
}
