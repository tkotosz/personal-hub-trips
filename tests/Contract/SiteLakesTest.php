<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activity;
use App\Domain\Name;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SiteSource;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemorySiteLakes;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresSiteLakes;
use App\Tests\Support\InventedLake;
use App\Tests\Support\PostgresSchema;
use Closure;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

use function Safe\json_decode;

/** The same cases for the list of the lakes on the owner's site, in memory and in PostgreSQL. */
final class SiteLakesTest extends TestCase
{
    private const string NOON = '2026-12-10T12:00:00Z';

    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): SiteLakes}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): SiteLakes => new InMemorySiteLakes()];
        yield 'PostgreSQL' => [static function (): SiteLakes {
            self::$schema = PostgresSchema::create();

            return new PostgresSiteLakes(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): SiteLakes $store */
    #[DataProvider('stores')]
    public function testNothingIsWrittenWhileItIsOff(Closure $store): void
    {
        $list = $store();
        self::assertEquals(new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), false), $list->settings());

        $list->publish(self::source('r1'), self::nothing(...), new DateTimeImmutable(self::NOON));
        $list->rebuild(self::nothing(...));
        $list->save(self::list(isOn: false), self::nothing(...));

        self::assertEquals(self::list(isOn: false), $list->settings());
        self::assertNull(self::content($list));
        self::assertFalse($list->isDue(new DateTimeImmutable('2027-01-01T00:00:00Z')));
    }

    /** @param Closure(): SiteLakes $store */
    #[DataProvider('stores')]
    public function testTheCopyIsMadeOfWhatTheServicesSaidAndSwitchingItOffClearsIt(Closure $store): void
    {
        $list = $store();
        $noon = new DateTimeImmutable(self::NOON);

        $list->save(self::list(isOn: true), self::nothing(...));
        self::assertNull(self::content($list), 'the services were not asked yet');
        self::assertTrue($list->isDue($noon));

        $list->publish(self::source('r1', 'r2'), self::ids(...), $noon);
        self::assertSame(['rides' => ['r1', 'r2'], 'off' => 2], self::content($list));
        self::assertFalse($list->isDue($noon));
        self::assertTrue($list->isDue($noon->modify('+1 second')));

        $list->rebuild(static fn (SiteSource $source): array => ['anew' => self::ids($source)]);
        self::assertSame(['anew' => ['rides' => ['r1', 'r2'], 'off' => 2]], self::content($list));
        self::assertTrue($list->isDue($noon), 'the owner changed something');

        $list->publish(self::source('r3'), self::ids(...), $noon);
        $list->save(self::list(isOn: true), static fn (SiteSource $source): ?array => null);
        self::assertNull(self::content($list), 'there is nothing to show');
        self::assertTrue($list->isDue($noon));
        $list->rebuild(self::ids(...));
        self::assertSame(['rides' => ['r3'], 'off' => 1], self::content($list));

        $list->save(self::list(isOn: false), self::nothing(...));
        self::assertNull(self::content($list));
        $list->save(self::list(isOn: true), self::nothing(...));
        self::assertNull(self::content($list), 'nothing of before comes back');
    }

    public function testWhoeverWritesItWaitsForTheOneBefore(): void
    {
        $schema = PostgresSchema::create();
        self::$schema = $schema;
        $list = new PostgresSiteLakes(new Database($schema->pdo));
        $list->save(self::list(isOn: true), self::nothing(...));
        $other = $schema->another();
        $other->exec("SET lock_timeout = '100ms'");
        $second = new PostgresSiteLakes(new Database($other));
        $waited = 0;

        $list->publish(self::source('r1'), static function (SiteSource $source) use ($second, &$waited): array {
            $now = new DateTimeImmutable(self::NOON);
            foreach (
                [
                    static fn () => $second->save(self::list(isOn: false), self::nothing(...)),
                    static fn () => $second->rebuild(self::nothing(...)),
                    static fn () => $second->publish($source, self::nothing(...), $now),
                ] as $write
            ) {
                try {
                    $write();
                } catch (RuntimeException $exception) {
                    $cause = $exception->getPrevious();
                    $waited += $cause instanceof PDOException && $cause->getCode() === '55P03' ? 1 : 0;
                }
            }

            return self::ids($source);
        }, new DateTimeImmutable(self::NOON));

        self::assertSame(3, $waited, 'each gave up waiting for the lock');
        self::assertSame(['rides' => ['r1'], 'off' => 1], self::content($list));
    }

    private static function list(bool $isOn): SiteLakeList
    {
        return new SiteLakeList(Name::fromTrusted('Lakes of Northland'), Words::fromTrusted('Ten of them'), $isOn);
    }

    /** What the services say of these rides, all of them kept off the site. */
    private static function source(string ...$rides): SiteSource
    {
        return new SiteSource(array_values(array_map(
            static fn (string $id): Activity => InventedLake::ride($id, self::NOON, isOffSite: true),
            $rides,
        )), [], []);
    }

    /** @return array{rides: list<string>, off: int} */
    private static function ids(SiteSource $source): array
    {
        return [
            'rides' => array_map(static fn (Activity $ride): string => $ride->id->asString(), $source->activities),
            'off' => count(array_filter(
                $source->activities,
                static fn (Activity $ride): bool => $ride->isOffSite,
            )),
        ];
    }

    private static function nothing(SiteSource $source): never
    {
        throw new LogicException('There is nothing to make a copy of');
    }

    private static function content(SiteLakes $list): mixed
    {
        if ($list instanceof InMemorySiteLakes) {
            return $list->content;
        }
        self::assertNotNull(self::$schema);
        $content = new Database(self::$schema->pdo)->rows('SELECT content FROM site_lakes')[0]->textOrNull('content');

        return $content === null ? null : json_decode($content, true);
    }
}
