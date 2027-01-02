<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Day;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\SharedPage;
use App\Domain\Shares;
use App\Domain\TimeZone;
use App\Domain\Trip;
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
        self::assertSame('c2', $shares->clipAt($share->address, 'p2'));
        self::assertNull($shares->clipAt($share->address, 'p1'));
        self::assertSame('g1', $shares->fileAt($share->address, 'way'));
        self::assertNull($shares->fileAt($share->address, 'p1'));
        self::assertJsonStringEqualsJsonString('[{"number": 1}]', $shares->sightsAt($share->address) ?? '');
        self::assertNull($shares->contentAt($shares->nextAddress()));
        self::assertNull($shares->pictureAt($shares->nextAddress(), 'p1'));
        self::assertNull($shares->clipAt($shares->nextAddress(), 'p2'));
        self::assertNull($shares->fileAt($shares->nextAddress(), 'way'));
        self::assertNull($shares->sightsAt($shares->nextAddress()));

        $shares->publish($share, new SharedPage(['name' => 'Over'], []), new DateTimeImmutable(self::NOON));
        self::assertNull($shares->sightsAt($share->address), 'no plan is shown any more');
        self::assertNull($shares->fileAt($share->address, 'way'));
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
        self::assertNull($shares->clipAt($old->address, 'p2'));
        self::assertNull($shares->fileAt($old->address, 'way'));
        self::assertNull($shares->sightsAt($old->address));
        $shares->publish($old, self::page('with photos'), new DateTimeImmutable(self::NOON));
        self::assertNull($shares->contentAt($old->address));

        // ended and shared again while a copy was made
        $shares->end($trip->id);
        $new = self::share($shares, $trip);
        $shares->publish($old, self::page('with photos'), new DateTimeImmutable(self::NOON));
        self::assertNull($shares->contentAt($old->address));
        self::assertNull($shares->contentAt($new->address));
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
        return new SharedPage(['name' => $name], ['p1' => 'f1'], ['p2' => 'c2'], ['way' => 'g1'], [['number' => 1]]);
    }

    private static function trip(Trips $trips): Trip
    {
        $trip = new Trip(
            $trips->nextId(),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable(self::NOON),
        );
        $trips->add($trip);

        return $trip;
    }
}
