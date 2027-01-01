<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Recording;
use App\Domain\Recordings;
use App\Infrastructure\InMemory\InMemoryRecordings;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresRecordings;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

use function Safe\file_get_contents;

/** The same cases for the recordings, in memory and in PostgreSQL. */
final class RecordingsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): Recordings}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Recordings => new InMemoryRecordings()];
        yield 'PostgreSQL' => [static function (): Recordings {
            self::$schema = PostgresSchema::create();

            return new PostgresRecordings(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): Recordings $store */
    #[DataProvider('stores')]
    public function testRecordingsAreKeptUntilTheActivityHasAnother(Closure $store): void
    {
        $recordings = $store();
        $recording = Recording::fromStore(
            [100, -3, 250],
            [[1777626000, 10.5, 20.0], [1777626060, 11.0, -20.12345]],
            new DateTimeImmutable('2026-05-01T12:30:00Z'),
        );
        $empty = Recording::fromStore([], [], null);
        self::assertSame([], $recordings->of([self::activity('a1', 600)]));

        $recordings->keep(self::activity('a1', 600), $recording);
        $recordings->keep(self::activity('a2', 600), $empty);

        self::assertEquals(['a1' => $recording, 'a2' => $empty], $recordings->of([
            self::activity('a1', 600),
            self::activity('a2', 600),
            self::activity('a3', 600),
        ]));
        self::assertSame([], $recordings->of([self::activity('a1', 700)]), 'it is another recording now');

        $recordings->keep(self::activity('a1', 700), $empty);

        self::assertEquals(['a1' => $empty], $recordings->of([self::activity('a1', 700)]));
    }

    public function testTheEmptyOnesKeptBeforeAreReadAgain(): void
    {
        self::$schema = PostgresSchema::create();
        $pdo = self::$schema->pdo;
        // as it was before: an empty one may have been a file that could not be read
        $pdo->exec('ALTER TABLE recordings DROP COLUMN ended_at');
        $insert = $pdo->prepare('INSERT INTO recordings (activity, version, heights, places) VALUES (?, ?, ?, ?)');
        $insert->execute(['a1', self::activity('a1', 600)->version(), '[]', '[]']);
        $insert->execute(['a2', self::activity('a2', 600)->version(), '[5]', '[[1777626000, 10.5, 20]]']);

        $pdo->exec(file_get_contents(dirname(__DIR__, 2) . '/migrations/006-ends-of-recordings.sql'));

        $kept = new PostgresRecordings(new Database($pdo))->of([self::activity('a1', 600), self::activity('a2', 600)]);
        self::assertSame(['a2'], array_keys($kept));
        self::assertSame(1777626000, $kept['a2']->end?->getTimestamp());
    }

    private static function activity(string $id, int $seconds): Activity
    {
        return new Activity(
            HubId::fromTrusted($id),
            'cycling',
            'Ride',
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            $seconds,
            4000.0,
            null,
            [],
            null,
            [],
            [],
        );
    }
}
