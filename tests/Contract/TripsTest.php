<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\PickedPhotos;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryTrips;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/** The same cases for the trips, in memory and in PostgreSQL. */
final class TripsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): Trips}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Trips => new InMemoryTrips()];
        yield 'PostgreSQL' => [static function (): Trips {
            self::$schema = PostgresSchema::create();

            return new PostgresTrips(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): Trips $store */
    #[DataProvider('stores')]
    public function testTripsAreKeptAsTheyWereAdded(Closure $store): void
    {
        $trips = $store();
        $full = self::full($trips);
        $bare = self::bare($trips, '2026-08-10');
        self::assertSame([], $trips->all());
        self::assertNull($trips->of($full->id));

        $trips->add($full);
        $trips->add($bare);

        self::assertEquals([$bare, $full], $trips->all(), 'the one that began last first');
        self::assertEquals($full, $trips->of($full->id));
        self::assertEquals($bare, $trips->of($bare->id));
    }

    /** @param Closure(): Trips $store */
    #[DataProvider('stores')]
    public function testAChange(Closure $store): void
    {
        $trips = $store();
        $trip = self::full($trips);
        $trips->add($trip);

        $changed = $trips->change($trip->id, static fn (Trip $trip): Trip => $trip
            ->named(Name::fromTrusted('Golden Coast'))
            ->captioned(HubId::fromTrusted('p1'), Words::none())
            ->withAgain(HubId::fromTrusted('a1'))
            ->withDay($trip->day(Day::fromTrusted('2026-05-01'))->withMainPhoto(null))
            ->withDay($trip->day(Day::fromTrusted('2026-05-02'))->noted(Words::fromTrusted('Sun'))));

        self::assertInstanceOf(Trip::class, $changed);
        self::assertSame('Golden Coast', $changed->name->asString());
        self::assertSame([], $changed->captions);
        self::assertEquals($changed, $trips->of($trip->id));
    }

    /** @param Closure(): Trips $store */
    #[DataProvider('stores')]
    public function testAnErrorChangesNothing(Closure $store): void
    {
        $trips = $store();
        $trip = self::full($trips);
        $trips->add($trip);
        $error = new InvalidValue('name', 'INVALID', 'No.');

        self::assertSame($error, $trips->change($trip->id, static fn (Trip $trip): InvalidValue => $error));
        $nothing = $trips->change($trips->nextId(), static fn (Trip $trip): Trip => $trip);
        self::assertInstanceOf(NoSuchTrip::class, $nothing);
        try {
            $trips->change($trip->id, static fn (Trip $trip): Trip => throw new RuntimeException('Broken'));
            self::fail('It did not throw');
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }

        self::assertEquals([$trip], $trips->all());
    }

    /** @param Closure(): Trips $store */
    #[DataProvider('stores')]
    public function testRemoved(Closure $store): void
    {
        $trips = $store();
        $full = self::full($trips);
        $bare = self::bare($trips, '2026-08-10');
        $trips->add($full);
        $trips->add($bare);

        $trips->remove($full->id);
        $trips->remove($full->id);

        self::assertEquals([$bare], $trips->all());
    }

    /** Two changes at once would each keep what they knew of the trip, and the later one undo the earlier. */
    public function testASecondChangeWaitsForTheFirst(): void
    {
        $schema = PostgresSchema::create();
        self::$schema = $schema;
        $trips = new PostgresTrips(new Database($schema->pdo));
        $trip = self::bare($trips, '2026-08-10');
        $trips->add($trip);
        $other = $schema->another();
        $other->exec("SET lock_timeout = '100ms'");
        $second = new PostgresTrips(new Database($other));
        $waited = false;

        $trips->change($trip->id, static function (Trip $trip) use ($second, &$waited): Trip {
            try {
                $second->change($trip->id, static fn (Trip $trip): Trip => $trip);
            } catch (RuntimeException $exception) {
                $cause = $exception->getPrevious();
                $waited = $cause instanceof PDOException && $cause->getCode() === '55P03';
            }

            return $trip;
        });

        self::assertTrue($waited, 'it gave up waiting for the lock');
    }

    /** One before 010-main-photos writes the days anew with each change, as `write()` did then. */
    public function testAnOlderReleaseLosesNoMainPhoto(): void
    {
        self::$schema = PostgresSchema::create();
        $trips = new PostgresTrips(new Database(self::$schema->pdo));
        $trip = self::full($trips);
        $trips->add($trip);

        self::$schema->pdo->exec(
            'CREATE TEMPORARY TABLE read AS SELECT trip, day, title, note, photos, suggested_from FROM trip_days;'
            . ' DELETE FROM trip_days;'
            . ' INSERT INTO trip_days (trip, day, title, note, photos, suggested_from) SELECT * FROM read',
        );

        self::assertEquals($trip, $trips->of($trip->id));
    }

    private static function full(Trips $trips): Trip
    {
        $chosen = PickedPhotos::chosen(array_map(HubId::fromTrusted(...), ['p1', 'p2']));
        self::assertInstanceOf(PickedPhotos::class, $chosen);
        $trip = self::bare($trips, '2026-05-01')
            ->told(Words::fromTrusted("Three days\nof sun"))
            ->coveredBy(HubId::fromTrusted('p2'))
            ->captioned(HubId::fromTrusted('p1'), Words::fromTrusted('Árvíztűrő "tide"'))
            ->without(HubId::fromTrusted('a1'))
            ->without(HubId::fromTrusted('a2'));

        return $trip
            ->withDay($trip->day(Day::fromTrusted('2026-05-01'))
                ->called(Words::fromTrusted('The sea'))
                ->noted(Words::fromTrusted("Wind\nall day"))
                ->showing($chosen)
                ->withMainPhoto(HubId::fromTrusted('p2')))
            ->withDay($trip->day(Day::fromTrusted('2026-05-02'))
                ->showing(PickedPhotos::suggested([HubId::fromTrusted('p3')], 250))
                // one that is not among them now
                ->withMainPhoto(HubId::fromTrusted('p9')))
            ->withDay($trip->day(Day::fromTrusted('2026-05-03'))->showing(PickedPhotos::suggested([], 0)));
    }

    private static function bare(Trips $trips, string $first): Trip
    {
        return new Trip(
            $trips->nextId(),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted($first), Day::fromTrusted($first)->next()->next()),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable('2026-12-10T12:00:00.123456Z'),
        );
    }
}
