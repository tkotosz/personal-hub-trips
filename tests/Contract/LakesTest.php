<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\Name;
use App\Domain\NoSuchLake;
use App\Domain\PickedPhotos;
use App\Domain\TimeZone;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryLakes;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresLakes;
use App\Infrastructure\RandomUuid;
use App\Tests\Support\InventedLake;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/** The same cases for the lakes, in memory and in PostgreSQL. */
final class LakesTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): Lakes}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Lakes => new InMemoryLakes()];
        yield 'PostgreSQL' => [static function (): Lakes {
            self::$schema = PostgresSchema::create();

            return new PostgresLakes(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): Lakes $store */
    #[DataProvider('stores')]
    public function testLakesAreKeptAsTheyWereAdded(Closure $store): void
    {
        $lakes = $store();
        $full = self::full();
        $bare = self::bare();
        self::assertSame([], $lakes->all());
        self::assertNull($lakes->of($full->id));

        $lakes->add($full);
        $lakes->add($bare);

        self::assertEquals([$bare, $full], $lakes->all(), 'the longest loop first');
        self::assertEquals($full, $lakes->of($full->id));
        self::assertEquals($bare, $lakes->of($bare->id));
    }

    /** @param Closure(): Lakes $store */
    #[DataProvider('stores')]
    public function testAChange(Closure $store): void
    {
        $lakes = $store();
        $lake = self::full();
        $lakes->add($lake);

        $changed = $lakes->change($lake->id, static fn (Lake $lake): Lake => new Lake(
            $lake->id,
            Name::fromTrusted('Lantern Lake'),
            9000,
            TimeZone::fromTrusted('Europe/Paris'),
            Words::none(),
            false,
            null,
            ['another'],
            ['one', 'two'],
            $lake->createdAt,
            [InventedLake::lap('r9')],
        ));

        self::assertInstanceOf(Lake::class, $changed);
        self::assertSame('Lantern Lake', $changed->name->asString());
        self::assertEquals([$changed], $lakes->all());
    }

    /** @param Closure(): Lakes $store */
    #[DataProvider('stores')]
    public function testAnErrorChangesNothing(Closure $store): void
    {
        $lakes = $store();
        $lake = self::full();
        $lakes->add($lake);
        $error = new InvalidValue('name', 'INVALID', 'No.');

        self::assertSame($error, $lakes->change($lake->id, static fn (Lake $lake): InvalidValue => $error));
        $nothing = $lakes->change($lakes->nextId(), static fn (Lake $lake): Lake => $lake);
        self::assertInstanceOf(NoSuchLake::class, $nothing);
        try {
            $lakes->change($lake->id, static fn (Lake $lake): Lake => throw new RuntimeException('Broken'));
            self::fail('It did not throw');
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }

        self::assertEquals([$lake], $lakes->all());
    }

    /** @param Closure(): Lakes $store */
    #[DataProvider('stores')]
    public function testRemoved(Closure $store): void
    {
        $lakes = $store();
        $full = self::full();
        $bare = self::bare();
        $lakes->add($full);
        $lakes->add($bare);

        $lakes->remove($full->id);
        $lakes->remove($full->id);

        self::assertEquals([$bare], $lakes->all());
    }

    /** @param Closure(): Lakes $store */
    #[DataProvider('stores')]
    public function testWhatFollowsARemovalSeesThatItIsGone(Closure $store): void
    {
        $lakes = $store();
        $full = self::full();
        $bare = self::bare();
        $lakes->add($full);
        $lakes->add($bare);
        $left = null;

        $lakes->remove($full->id, static function () use ($lakes, &$left): void {
            $left = $lakes->all();
        });

        self::assertEquals([$bare], $left);
    }

    public function testALakeStaysWhenWhatFollowsItsRemovalFails(): void
    {
        self::$schema = PostgresSchema::create();
        $lakes = new PostgresLakes(new Database(self::$schema->pdo));
        $lake = self::full();
        $lakes->add($lake);

        try {
            $lakes->remove($lake->id, static fn () => throw new RuntimeException('Broken'));
            self::fail('It did not throw');
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }

        self::assertEquals([$lake], $lakes->all());
    }

    public function testASecondChangeWaitsForTheFirst(): void
    {
        $schema = PostgresSchema::create();
        self::$schema = $schema;
        $lakes = new PostgresLakes(new Database($schema->pdo));
        $lake = self::bare();
        $lakes->add($lake);
        $other = $schema->another();
        $other->exec("SET lock_timeout = '100ms'");
        $second = new PostgresLakes(new Database($other));
        $waited = false;

        $lakes->change($lake->id, static function (Lake $lake) use ($second, &$waited): Lake {
            try {
                $second->change($lake->id, static fn (Lake $lake): Lake => $lake);
            } catch (RuntimeException $exception) {
                $cause = $exception->getPrevious();
                $waited = $cause instanceof PDOException && $cause->getCode() === '55P03';
            }

            return $lake;
        });

        self::assertTrue($waited, 'it gave up waiting for the lock');
    }

    private static function full(): Lake
    {
        $chosen = PickedPhotos::chosen(array_map(HubId::fromTrusted(...), ['p2', 'p1']));
        self::assertInstanceOf(PickedPhotos::class, $chosen);
        $laps = [
            Lap::of(RandomUuid::next(), array_map(HubId::fromTrusted(...), ['r2', 'r1']), isByHand: true, isPart: false)
                ->titled(Words::fromTrusted('Két nap, "slow"'))
                ->notTheFastest(Words::fromTrusted('A gap'))
                ->showing($chosen),
            InventedLake::leftOut('r3')->asPart(),
        ];
        // a lake has them in no order: this is the one both stores give them in
        usort($laps, static fn (Lap $a, Lap $b): int => $a->id->asString() <=> $b->id->asString());

        return InventedLake::with(...$laps);
    }

    private static function bare(): Lake
    {
        return new Lake(
            RandomUuid::next(),
            Name::fromTrusted('Lantern Lake'),
            40_000,
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            false,
            null,
            ['around'],
            [],
            new DateTimeImmutable('2026-12-11T12:00:00.123456Z'),
        );
    }
}
