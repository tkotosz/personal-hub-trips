<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Day;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\PublicPlan;
use App\Domain\Plan\TripPlan;
use App\Domain\Plan\TripPlans;
use App\Domain\PublicPages;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Words;
use App\Infrastructure\Gpx\GpxTrailFiles;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemorySite;
use App\Infrastructure\InMemory\InMemoryTrips;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresPublicPages;
use App\Infrastructure\Postgres\PostgresTripPlans;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Tests\Support\InventedPlan;
use App\Tests\Support\InventedRide;
use App\Tests\Support\PostgresSchema;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/** The same cases for what is planned, in memory and in PostgreSQL. */
final class TripPlansTest extends TestCase
{
    private static ?PostgresSchema $schema = null;
    private Trips $trips;
    private TripPlans $plans;
    private PublicPages $public;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{bool}> whether it is PostgreSQL */
    public static function stores(): iterable
    {
        yield 'in memory' => [false];
        yield 'PostgreSQL' => [true];
    }

    #[DataProvider('stores')]
    public function testAPlanIsKeptAsItIs(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $this->trips->add($trip);
        self::assertEquals(TripPlan::none(), $this->plans->planOf($trip->id));
        self::assertSame([], $this->plans->planned());

        $changed = $this->plans->changePlan($trip->id, static fn (Trip $found, TripPlan $plan): TripPlan
            => $plan->isNew && $found->id->asString() === $trip->id->asString() ? InventedPlan::plan() : $plan);

        self::assertEquals($trip, $changed);
        self::assertEquals(InventedPlan::plan(), $this->plans->planOf($trip->id));
        self::assertSame([$trip->id->asString() => true], $this->plans->planned());
        self::assertEquals($trip, $this->trips->of($trip->id), 'the trip itself is the same');
    }

    #[DataProvider('stores')]
    public function testATripThatIsAddedWithItsPlan(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();

        $this->trips->add($trip, InventedPlan::plan());

        self::assertEquals(InventedPlan::plan(), $this->plans->planOf($trip->id));
    }

    #[DataProvider('stores')]
    public function testAPlanChangesWithinAChangeOfItsTrip(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $this->trips->add($trip);

        $this->trips->change($trip->id, function (Trip $trip): Trip {
            $this->plans->changePlan($trip->id, static fn (): TripPlan => InventedPlan::plan());

            return $trip->named(Name::fromTrusted('Golden Coast'));
        });

        self::assertSame('Golden Coast', $this->trips->of($trip->id)?->name->asString());
        self::assertEquals(InventedPlan::plan(), $this->plans->planOf($trip->id));
    }

    #[DataProvider('stores')]
    public function testAnErrorChangesNothing(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $this->trips->add($trip, InventedPlan::plan());
        $error = PlanMistakes::noSuchVersion();

        self::assertSame($error, $this->plans->changePlan($trip->id, static fn (): PlanMistakes => $error));
        self::assertInstanceOf(NoSuchTrip::class, $this->plans->changePlan(
            $this->trips->nextId(),
            static fn (): TripPlan => InventedPlan::plan(),
        ));
        self::assertEquals(InventedPlan::plan(), $this->plans->planOf($trip->id));
    }

    #[DataProvider('stores')]
    public function testPicturesAreKeptWhileASightShowsThem(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $this->trips->add($trip);

        $this->saveSights($trip, [
            ['name' => 'The mill', 'picture' => InventedRide::picture('a mill')],
            ['name' => 'The tower', 'picture' => InventedRide::picture('a tower')],
        ]);
        self::assertSame(['a mill', 'a tower'], $this->pictures($trip));
        $this->saveSights($trip, [
            ['name' => 'The tower'],
            ['name' => 'The lake', 'picture' => InventedRide::picture('a lake')],
        ]);

        self::assertSame(['a lake', 'a tower'], $this->pictures($trip));
        $this->saveSights($trip, []);
        self::assertSame([], $this->pictures($trip));
    }

    #[DataProvider('stores')]
    public function testAYear(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $planned = $this->trip('2026-12-30');
        $bare = $this->trip('2026-05-01');
        $this->trips->add($planned, InventedPlan::plan());
        $this->trips->add($bare);
        $this->trips->add($this->trip('2028-01-01'));

        self::assertEquals(
            [PlannedTrip::of($bare, TripPlan::none()), PlannedTrip::of($planned, InventedPlan::plan())],
            $this->plans->inYear(2026),
        );
        self::assertEquals([PlannedTrip::of($planned, InventedPlan::plan())], $this->plans->inYear(2027));
        self::assertSame([], $this->plans->inYear(2025));
    }

    #[DataProvider('stores')]
    public function testTheOutingsOnEachTrail(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$one, $other] = ['0198c2a0-0000-4000-8000-000000000001', '0198c2a0-0000-4000-8000-000000000002'];
        $on = static fn (string $trail): TripPlan => new TripPlan(
            PlanHead::fromStore(['trailId' => $trail, 'stages' => [1]]),
            InventedPlan::plan()->days,
        );
        [$later, $first, $elsewhere] = [$this->trip('2026-08-10'), $this->trip(), $this->trip()];
        $this->trips->add($later, $on($one));
        $this->trips->add($first, $on($one));
        $this->trips->add($elsewhere, $on($other));
        $this->trips->add($this->trip(), InventedPlan::plan());
        $this->trips->add($this->trip());

        self::assertEquals([
            $one => [PlannedTrip::of($first, $on($one)), PlannedTrip::of($later, $on($one))],
            $other => [PlannedTrip::of($elsewhere, $on($other))],
        ], $this->plans->onTrails());
    }

    #[DataProvider('stores')]
    public function testATripThatGetsShorterKeepsThePlanOfTheDaysItLost(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $last = PlanDay::fromStore(3, 1, [
            'kind' => 'RIDE',
            'route' => ['distanceMeters' => 9000.0, 'climbMeters' => 80],
        ]);
        $this->trips->add($trip, new TripPlan(PlanHead::none(), [3 => $last]));

        $first = $trip->period->first();
        $this->trips->change($trip->id, static fn (Trip $trip): Trip
            => $trip->during(Period::fromTrusted($first, $first->next()), $trip->zone));

        self::assertEquals([3 => $last], $this->plans->planOf($trip->id)->days);
        self::assertSame(0, $this->plans->inYear(2026)[0]->meters(), 'but it does not count');
    }

    #[DataProvider('stores')]
    public function testItGoesWithTheTrip(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip('2027-05-01');
        $this->trips->add($trip, InventedPlan::plan());
        $this->saveSights($trip, [['name' => 'The mill', 'picture' => InventedRide::picture('a mill')]]);

        $this->trips->remove($trip->id);

        self::assertEquals(TripPlan::none(), $this->plans->planOf($trip->id));
        self::assertSame([], $this->plans->pictures($trip->id));
        self::assertSame([], $this->plans->planned());
        self::assertSame([], $this->public->plans(new DateTimeImmutable('2026-01-01T00:00:00Z')));
    }

    #[DataProvider('stores')]
    public function testDaysOff(bool $isPostgres): void
    {
        $this->open($isPostgres);
        self::assertNull($this->plans->daysOffIn(2026));

        $this->plans->allowDaysOff(2026, 25);
        $this->plans->allowDaysOff(2027, 26);
        $this->plans->allowDaysOff(2026, 20);

        self::assertSame([20, 26], [$this->plans->daysOffIn(2026), $this->plans->daysOffIn(2027)]);
    }

    #[DataProvider('stores')]
    public function testWhatVisitorsRead(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $later = $this->trip('2026-08-10');
        $next = $this->trip('2026-05-01');
        $this->trips->add($later, InventedPlan::plan());
        $this->trips->add($next, InventedPlan::plan());
        $this->trips->add($this->trip('2026-06-01'), new TripPlan(PlanHead::none()));

        $plans = $this->public->plans(new DateTimeImmutable('2026-04-30T22:59:59Z'));

        self::assertEquals([
            new PublicPlan(
                'Silver Coast',
                'From the gate to the mill',
                '2026-05',
                10_000,
                new DateTimeImmutable('2026-04-30T23:00:00Z'),
            ),
            new PublicPlan(
                'Silver Coast',
                'From the gate to the mill',
                '2026-08',
                10_000,
                new DateTimeImmutable('2026-08-09T23:00:00Z'),
            ),
        ], $plans);
        self::assertCount(1, $this->public->plans(new DateTimeImmutable('2026-04-30T23:00:00Z')), 'one has begun');

        $this->trips->change($later->id, static fn (Trip $trip): Trip
            => $trip->named(Name::fromTrusted('Golden Coast')));
        $now = new DateTimeImmutable('2026-07-01T00:00:00Z');
        self::assertSame('Golden Coast', $this->public->plans($now)[0]->name);
    }

    /** An older release knows nothing of the plans on the site: it must not leave there when the owner is away. */
    public function testAnOlderReleaseMovesATrip(): void
    {
        $this->open(true);
        $trip = $this->trip('2026-08-10');
        $this->trips->add($trip, InventedPlan::plan());
        self::assertNotNull(self::$schema);
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');

        self::$schema->pdo->exec("UPDATE trips SET text = 'Along the coast', first_day = first_day");
        $said = [count($this->public->plans($now))];
        self::$schema->pdo->exec("UPDATE trips SET first_day = '2026-08-09'");
        $said[] = count($this->public->plans($now));
        $this->trips->change($trip->id, static fn (Trip $trip): Trip => $trip);
        $said[] = count($this->public->plans($now));

        self::assertSame([1, 0, 1], $said, 'gone when it moved, and there again with the next change');
    }

    /** The plan is changed under the lock of its trip: one change waits for the other, whichever it is of. */
    public function testAChangeOfThePlanWaitsForOneOfTheTrip(): void
    {
        $this->open(true);
        $trip = $this->trip();
        $this->trips->add($trip);
        self::assertNotNull(self::$schema);
        $other = self::$schema->another();
        $other->exec("SET lock_timeout = '100ms'");
        $database = new Database($other);
        $trips = new PostgresTrips($database);
        $plans = new PostgresTripPlans($database, $trips);
        $change = static fn (Trip $trip, TripPlan $plan): TripPlan => $plan;
        $waited = [];
        $try = static function (callable $second) use (&$waited): void {
            try {
                $second();
            } catch (RuntimeException $exception) {
                $cause = $exception->getPrevious();
                $waited[] = $cause instanceof PDOException ? $cause->getCode() : null;
            }
        };

        $this->trips->change($trip->id, static function (Trip $trip) use ($try, $plans, $change): Trip {
            $try(static fn (): mixed => $plans->changePlan($trip->id, $change));

            return $trip;
        });
        $this->plans->changePlan($trip->id, static function (Trip $trip, TripPlan $plan) use ($try, $trips): TripPlan {
            $try(static fn (): mixed => $trips->change($trip->id, static fn (Trip $trip): Trip => $trip));

            return $plan;
        });

        self::assertSame(['55P03', '55P03'], $waited, 'each gave up waiting for the lock');
    }

    private function open(bool $isPostgres): void
    {
        if ($isPostgres) {
            self::$schema = PostgresSchema::create();
            $database = new Database(self::$schema->pdo);
            $this->trips = $trips = new PostgresTrips($database);
            $this->plans = new PostgresTripPlans($database, $trips);
            $this->public = new PostgresPublicPages($database);

            return;
        }
        $this->public = $site = new InMemorySite();
        $this->trips = $this->plans = new InMemoryTrips(site: $site);
    }

    /** @param list<array<string, string>> $sights of the first day */
    private function saveSights(Trip $trip, array $sights): void
    {
        $files = new InMemoryFiles();
        $given = new GivenFiles(new GpxTrailFiles($files), $files);
        $this->plans->changePlan($trip->id, static fn (Trip $trip, TripPlan $plan): TripPlan|PlanMistakes
            => Given::from(['kind' => 'RIDE', 'sights' => $sights], static fn (Given $day): TripPlan
                => $plan->withDay(PlanDay::read($day, $plan->day(1), $given))));
    }

    /** @return list<string> what they show */
    private function pictures(Trip $trip): array
    {
        $shown = array_map(InventedRide::shown(...), array_values($this->plans->pictures($trip->id)));
        sort($shown);

        return $shown;
    }

    private function trip(string $first = '2026-05-01'): Trip
    {
        return new Trip(
            $this->trips->nextId(),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted($first), Day::fromTrusted($first)->next()->next()),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable('2025-12-10T12:00:00.123456Z'),
        );
    }
}
