<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Day;
use App\Domain\Period;
use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\SharedPage;
use App\Domain\Shares;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\TripName;
use App\Domain\Trips;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryShares;
use App\Infrastructure\InMemory\InMemoryTrips;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresShares;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The same cases for the shares, in memory and in PostgreSQL, each with the trips they are of. */
final class SharesTest extends TestCase
{
    private const string NOON = '2026-12-10T12:00:00.123456Z';

    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): array{Shares, Trips}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $shares = new InMemoryShares();

            return [$shares, new InMemoryTrips($shares)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $database = new Database(self::$schema->pdo);

            return [new PostgresShares($database), new PostgresTrips($database)];
        }];
    }

    /** @param Closure(): array{Shares, Trips} $stores */
    #[DataProvider('stores')]
    public function testKeptAndEnded(Closure $stores): void
    {
        [$shares, $trips] = $stores();
        [$trip, $other] = [self::trip($trips), self::trip($trips)];
        self::assertNull($shares->of($trip->id));

        $share = self::share($shares, $trip, withNotes: false);
        self::share($shares, $other);

        self::assertEquals(
            new Share($trip->id, $share->address, true, false, new DateTimeImmutable(self::NOON), 1),
            $share,
        );
        self::assertEqualsCanonicalizing(
            [$trip->id->asString(), $other->id->asString()],
            array_keys($shares->all()),
        );
        $shares->end($trip->id);
        self::assertNull($shares->of($trip->id));
        $trips->remove($other->id);
        self::assertSame([], $shares->all());
    }

    /** @param Closure(): array{Shares, Trips} $stores */
    #[DataProvider('stores')]
    public function testACopyIsSeenAtItsAddressOnly(Closure $stores): void
    {
        [$shares, $trips] = $stores();
        $share = self::share($shares, self::trip($trips));
        self::assertNull($shares->contentAt($share->address), 'nothing before the first copy');

        $shares->publish($share, self::page('Árvíztűrő'), new DateTimeImmutable(self::NOON));

        self::assertJsonStringEqualsJsonString('{"name": "Árvíztűrő"}', $shares->contentAt($share->address) ?? '');
        self::assertSame('f1', $shares->pictureAt($share->address, 'p1'));
        self::assertNull($shares->pictureAt($share->address, 'p2'));
        self::assertNull($shares->contentAt($shares->nextAddress()));
        self::assertNull($shares->pictureAt($shares->nextAddress(), 'p1'));
    }

    /** @param Closure(): array{Shares, Trips} $stores */
    #[DataProvider('stores')]
    public function testACopyOfAnOlderStateIsRefused(Closure $stores): void
    {
        [$shares, $trips] = $stores();
        $trip = self::trip($trips);
        $old = self::share($shares, $trip);
        $shares->publish($old, self::page('with photos'), new DateTimeImmutable(self::NOON));

        // other things are shown: the copy of before is gone, and one still being made does not come back
        $shares->keep(new Share($trip->id, $old->address, false, false, $old->sharedAt));
        self::assertNull($shares->contentAt($old->address));
        $shares->publish($old, self::page('with photos'), new DateTimeImmutable(self::NOON));
        self::assertNull($shares->contentAt($old->address));

        // ended and shared again while a copy was made
        $shares->end($trip->id);
        $new = self::share($shares, $trip);
        $shares->publish($old, self::page('with photos'), new DateTimeImmutable(self::NOON));
        self::assertNull($shares->contentAt($old->address));
        self::assertNull($shares->contentAt($new->address));
    }

    /** @param Closure(): array{Shares, Trips} $stores */
    #[DataProvider('stores')]
    public function testWhatIsToBeRenewed(Closure $stores): void
    {
        [$shares, $trips] = $stores();
        $noon = new DateTimeImmutable(self::NOON);
        $next = static fn (int $hours): string => $shares->nextToRenew(
            $noon->modify(($hours - 1) . ' hours'),
            $noon->modify("$hours hours"),
        )?->trip->asString() ?? '';
        self::assertSame('', $next(0));
        [$one, $two] = [self::trip($trips), self::trip($trips)];
        $share = self::share($shares, $one);
        $shares->publish($share, self::page('one'), $noon);
        self::assertSame('', $next(1), 'an hour old is not older than an hour');

        $trips->change($one->id, static fn (Trip $trip): Trip => $trip->told(Words::fromTrusted('Sun')));
        self::assertSame($one->id->asString(), $next(1), 'the trip changed');
        self::share($shares, $two);
        self::assertSame($two->id->asString(), $next(1), 'one never tried goes before one tried again');
        self::assertSame($one->id->asString(), $next(2), 'one that could not be renewed holds up no other');
        self::assertSame($two->id->asString(), $next(3));

        self::assertNotNull($shares->contentAt($share->address), 'the old copy is seen until the new one is there');
        foreach ([$one, $two] as $trip) {
            $now = $shares->of($trip->id);
            self::assertNotNull($now);
            $shares->publish($now, self::page('new'), $noon);
        }
        self::assertSame('', $next(1));
        self::assertNotSame('', $next(2), 'more than an hour old');
    }

    public function testAnAddressCanNotBeGuessed(): void
    {
        $shares = new InMemoryShares();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/D', $shares->nextAddress()->asString());
        self::assertNotEquals($shares->nextAddress(), $shares->nextAddress());
        self::assertNotInstanceOf(ShareAddress::class, ShareAddress::from('short'));
    }

    private static function share(Shares $shares, Trip $trip, bool $withNotes = true): Share
    {
        $shares->keep(new Share(
            $trip->id,
            $shares->nextAddress(),
            true,
            $withNotes,
            new DateTimeImmutable(self::NOON),
        ));
        $share = $shares->of($trip->id);
        self::assertNotNull($share);

        return $share;
    }

    private static function page(string $name): SharedPage
    {
        return new SharedPage(['name' => $name], ['p1' => 'f1']);
    }

    private static function trip(Trips $trips): Trip
    {
        $trip = new Trip(
            $trips->nextId(),
            TripName::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable(self::NOON),
        );
        $trips->add($trip);

        return $trip;
    }
}
