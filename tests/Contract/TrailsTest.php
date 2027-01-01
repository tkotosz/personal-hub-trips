<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\DrawnStage;
use App\Domain\DrawnStamp;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrail;
use App\Domain\PickedPhotos;
use App\Domain\TimeZone;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\Trails;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryTrails;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresTrails;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/** The same cases for the trails, in memory and in PostgreSQL. */
final class TrailsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): Trails}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Trails => new InMemoryTrails()];
        yield 'PostgreSQL' => [static function (): Trails {
            self::$schema = PostgresSchema::create();

            return new PostgresTrails(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): Trails $store */
    #[DataProvider('stores')]
    public function testTrailsAreKeptAsTheyWereAdded(Closure $store): void
    {
        $trails = $store();
        $full = self::full($trails);
        $bare = self::bare($trails, '2026-12-11T12:00:00Z');
        self::assertSame([], $trails->all());
        self::assertNull($trails->of($full->id));
        self::assertNull($trails->line($full->id));

        $trails->add($full, self::line());
        $trails->add($bare, self::otherLine());

        self::assertEquals([$bare, $full], $trails->all(), 'the newest first');
        self::assertEquals($full, $trails->of($full->id));
        self::assertEquals($bare, $trails->of($bare->id));
        self::assertEquals(self::line(), $trails->line($full->id));
        self::assertEquals(self::otherLine(), $trails->line($bare->id));
    }

    /** @param Closure(): Trails $store */
    #[DataProvider('stores')]
    public function testAChange(Closure $store): void
    {
        $trails = $store();
        $trail = self::full($trails);
        $trails->add($trail, self::line());

        $changed = $trails->change($trail->id, static fn (Trail $trail): Trail => $trail
            ->named(Name::fromTrusted('Golden Way'))
            ->officially(null)
            ->told(Words::fromTrusted('From lake to gate'))
            ->coveredBy(HubId::fromTrusted('p1'))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a1'), false))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a2'), true)->withMainPhoto(HubId::fromTrusted('p4')))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a0'), true)));

        self::assertInstanceOf(Trail::class, $changed);
        self::assertSame('Golden Way', $changed->name->asString());
        self::assertNull($changed->officialMeters);
        self::assertEquals($changed, $trails->of($trail->id));
        self::assertEquals(self::line(), $trails->line($trail->id));
    }

    /** @param Closure(): Trails $store */
    #[DataProvider('stores')]
    public function testAnErrorChangesNothing(Closure $store): void
    {
        $trails = $store();
        $trail = self::full($trails);
        $trails->add($trail, self::line());
        $error = new InvalidValue('name', 'INVALID', 'No.');

        self::assertSame($error, $trails->change($trail->id, static fn (Trail $trail): InvalidValue => $error));
        $nothing = $trails->change($trails->nextId(), static fn (Trail $trail): Trail => $trail);
        self::assertInstanceOf(NoSuchTrail::class, $nothing);
        try {
            $trails->change($trail->id, static fn (Trail $trail): Trail => throw new RuntimeException('Broken'));
            self::fail('It did not throw');
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }

        self::assertEquals([$trail], $trails->all());
    }

    /** @param Closure(): Trails $store */
    #[DataProvider('stores')]
    public function testAnotherLine(Closure $store): void
    {
        $trails = $store();
        $trail = self::full($trails);
        $trails->add($trail, self::line());

        $trails->draw($trail->id, self::otherLine());
        $trails->draw($gone = $trails->nextId(), self::line());

        self::assertEquals(self::otherLine(), $trails->line($trail->id));
        self::assertEquals($trail, $trails->of($trail->id));
        self::assertNull($trails->line($gone), 'none for a trail that is not there');
    }

    /** @param Closure(): Trails $store */
    #[DataProvider('stores')]
    public function testRemoved(Closure $store): void
    {
        $trails = $store();
        $full = self::full($trails);
        $bare = self::bare($trails, '2026-12-11T12:00:00Z');
        $trails->add($full, self::line());
        $trails->add($bare, self::line());

        $trails->remove($full->id);
        $trails->remove($full->id);

        self::assertEquals([$bare], $trails->all());
        self::assertNull($trails->line($full->id));
    }

    /** Two changes at once would each keep what they knew of the trail, and the later one undo the earlier. */
    public function testASecondChangeWaitsForTheFirst(): void
    {
        $schema = PostgresSchema::create();
        self::$schema = $schema;
        $trails = new PostgresTrails(new Database($schema->pdo));
        $trail = self::bare($trails, '2026-12-11T12:00:00Z');
        $trails->add($trail, self::line());
        $other = $schema->another();
        $other->exec("SET lock_timeout = '100ms'");
        $second = new PostgresTrails(new Database($other));
        $waited = false;

        $trails->change($trail->id, static function (Trail $trail) use ($second, &$waited): Trail {
            try {
                $second->change($trail->id, static fn (Trail $trail): Trail => $trail);
            } catch (RuntimeException $exception) {
                $cause = $exception->getPrevious();
                $waited = $cause instanceof PDOException && $cause->getCode() === '55P03';
            }

            return $trail;
        });

        self::assertTrue($waited, 'it gave up waiting for the lock');
    }

    private static function line(): TrailLine
    {
        return self::drawn([
            new DrawnStage(6, 'Kő, "Gate"', [[10.0, 20.0, 100.0], [10.01, 20.01, 350.4]]),
            new DrawnStage(7, 'Mill', [[10.01, 20.01, 350.4], [-10.02, 20.03, -3.0]]),
        ], [new DrawnStamp('Tower', 10.01, 20.02), new DrawnStamp('Gate', 10.0, 20.0)]);
    }

    private static function otherLine(): TrailLine
    {
        return self::drawn([new DrawnStage(null, 'Lake', [[10.0, 20.0, 1.0], [10.001, 20.0, 2.0]])], []);
    }

    /**
     * @param list<DrawnStage> $stages
     * @param list<DrawnStamp> $stamps
     */
    private static function drawn(array $stages, array $stamps): TrailLine
    {
        $line = TrailLine::drawn($stages, $stamps);
        self::assertInstanceOf(TrailLine::class, $line);

        return $line;
    }

    private static function full(Trails $trails): Trail
    {
        $chosen = PickedPhotos::chosen(array_map(HubId::fromTrusted(...), ['p1', 'p2']));
        self::assertInstanceOf(PickedPhotos::class, $chosen);

        return self::bare($trails, '2026-12-10T12:00:00.123456Z')
            ->told(Words::fromTrusted("From gate\nto lake"))
            ->officially(21_000)
            ->coveredBy(HubId::fromTrusted('p2'))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a1'), true)
                ->noted(Words::fromTrusted('Árvíztűrő "fog"'))
                ->showing($chosen)
                ->withMainPhoto(HubId::fromTrusted('p2')))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a2'), false)
                ->showing(PickedPhotos::suggested([HubId::fromTrusted('p3')], 250))
                // one that is not among them now
                ->withMainPhoto(HubId::fromTrusted('p9')))
            ->answered(TrailAnswer::of(HubId::fromTrusted('a3'), true));
    }

    private static function bare(Trails $trails, string $createdAt): Trail
    {
        return new Trail(
            $trails->nextId(),
            Name::fromTrusted('Silver Way'),
            TrailKind::ByBike,
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            null,
            new DateTimeImmutable($createdAt),
        );
    }
}
