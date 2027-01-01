<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Position;
use App\Domain\Span;
use App\Infrastructure\Hub\HubPhotos;
use App\Infrastructure\Hub\Subgraph;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\FakePhotosService;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;

/** The same cases for the photos, in memory and read from the service photos. */
final class PhotosTest extends TestCase
{
    /** @return iterable<string, array{Closure(list<Photo>): Photos}> */
    public static function sources(): iterable
    {
        yield 'in memory' => [self::inMemory(...)];
        yield 'the service' => [self::theService(...)];
    }

    /** @param list<Photo> $photos */
    private static function inMemory(array $photos): Photos
    {
        $source = new InMemoryPhotos();
        foreach ($photos as $photo) {
            $source->photos[$photo->id->asString()] = $photo;
        }

        return $source;
    }

    /** @param list<Photo> $photos */
    private static function theService(array $photos): Photos
    {
        return new HubPhotos(new FakePhotosService($photos)->subgraph());
    }

    /** @param Closure(list<Photo>): Photos $source */
    #[DataProvider('sources')]
    public function testThoseOfATime(Closure $source): void
    {
        $photos = $source(self::photos());
        $day = self::span('2026-05-01T00:00:00Z', '2026-05-02T00:00:00Z');

        self::assertEquals([
            new Photo(HubId::fromTrusted('p1'), self::at('09:00'), false, self::place(), 400, 300),
            new Photo(HubId::fromTrusted('p2'), self::at('10:00'), true, null, null, null),
        ], $photos->in($day)->answer());
        self::assertSame(
            [2, 0, 1],
            $photos->count([
                $day,
                self::span('2026-04-01T00:00:00Z', '2026-04-02T00:00:00Z'),
                self::span('2026-05-01T10:00:00Z', '2026-05-01T10:01:00Z'),
            ])->answer(),
        );
        self::assertSame([], $photos->count([])->answer());
    }

    /** @param Closure(list<Photo>): Photos $source */
    #[DataProvider('sources')]
    public function testSomeByIdWithWhereTheirThumbnailsAre(Closure $source): void
    {
        $photos = $source(self::photos());

        $found = $photos->of(self::ids('p2', 'gone', 'p1'))->answer();

        self::assertSame(['p2', 'p1'], array_keys($found), 'in the order asked for');
        self::assertEquals([
            'p2' => new Photo(HubId::fromTrusted('p2'), self::at('10:00'), true, null, null, null, needsClip: true),
            'p1' => new Photo(
                HubId::fromTrusted('p1'),
                self::at('09:00'),
                false,
                self::place(),
                400,
                300,
                'f1',
                thumbnailPath: '/thumbnails/p1.webp',
            ),
        ], $found);
        self::assertSame([], $photos->of([])->answer());
    }

    public function testWithoutAPhotoToAskForNothingIsAsked(): void
    {
        $inMemory = new InMemoryPhotos();
        $inMemory->isReachable = false;
        $down = new HubPhotos(new Subgraph(new MockHttpClient(
            static fn (): never => throw new LogicException('It was asked'),
        ), 'http://photos.test', 'secret'));

        foreach ([$inMemory, $down] as $photos) {
            self::assertSame([], $photos->of([])->answer());
            self::assertSame([], $photos->count([])->answer());
            self::assertSame([], $photos->thumbnails([]));
            $photos->wantLarge([]);
            $photos->wantClips([]);
        }
    }

    /** @param Closure(list<Photo>): Photos $source */
    #[DataProvider('sources')]
    public function testTheThumbnailsThemselves(Closure $source): void
    {
        $photos = $source(self::photos());

        self::assertSame(['p1' => 'UklGRg=='], $photos->thumbnails(self::ids('p2', 'gone', 'p1')));
        self::assertSame([], $photos->thumbnails([]));
    }

    /** @return list<Photo> a photo with everything, and a video nothing was made of */
    private static function photos(): array
    {
        return [
            new Photo(
                HubId::fromTrusted('p1'),
                self::at('09:00'),
                false,
                self::place(),
                400,
                300,
                'f1',
                'UklGRg==',
            ),
            new Photo(HubId::fromTrusted('p2'), self::at('10:00'), true, null, null, null),
        ];
    }

    private static function place(): Position
    {
        return Position::fromTrusted(10.0, 20.5);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-05-01T$time:00Z");
    }

    private static function span(string $from, string $to): Span
    {
        return new Span(new DateTimeImmutable($from), new DateTimeImmutable($to));
    }

    /** @return list<HubId> */
    private static function ids(string ...$ids): array
    {
        return array_map(HubId::fromTrusted(...), array_values($ids));
    }
}
