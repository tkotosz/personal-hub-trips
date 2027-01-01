<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use App\Infrastructure\Hub\HubPhotos;
use App\Tests\Support\FakeService;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The photos read from the answers of their service, and what is asked of it. */
final class HubPhotosTest extends TestCase
{
    public function testThoseOfATimePageByPageTheFirstOneFirst(): void
    {
        $page = static fn (string $id, bool $isLast): array => ['photos' => [
            'nodes' => [self::photo($id)],
            'pageInfo' => ['hasNextPage' => !$isLast, 'endCursor' => "after $id"],
        ]];
        $service = new FakeService($page('p2', false), $page('p1', true));

        $photos = new HubPhotos($service->subgraph())->in(self::day());

        self::assertSame(['p1', 'p2'], array_map(static fn (Photo $photo): string => $photo->id->asString(), $photos));
        self::assertSame(
            ['from' => '2026-05-01T00:00:00.000Z', 'to' => '2026-05-02T00:00:00.000Z', 'after' => 'after p2'],
            $service->variables(1),
        );
    }

    public function testHowManyInOneRequest(): void
    {
        $service = new FakeService(['s0' => ['totalCount' => 250], 's1' => ['totalCount' => 0]]);

        self::assertSame([250, 0], new HubPhotos($service->subgraph())->count([self::day(), self::day()]));
        self::assertSame(1, $service->timesAsked());
        self::assertStringContainsString(
            's0: photos(first: 1, filter: { from: "2026-05-01T00:00:00.000Z", to: "2026-05-02T00:00:00.000Z" })',
            $service->query(0),
        );
    }

    public function testSomeById(): void
    {
        $service = new FakeService([
            'p0' => [
                ...self::photo('p1'),
                'kind' => 'VIDEO',
                'position' => ['latitude' => 10, 'longitude' => 20.5],
                'width' => 400,
                'height' => 300,
                'large' => ['id' => 'f1'],
                'thumbnail' => 'UklGRg==',
                'clip' => ['id' => 'c1'],
                'clipState' => 'READY',
            ],
            'p1' => null,
            'p2' => self::photo('p3'),
            'p3' => [...self::photo('p4'), 'kind' => 'VIDEO', 'clipState' => 'NONE'],
            'p4' => [...self::photo('p5'), 'kind' => 'VIDEO', 'clipState' => 'FAILED'],
        ]);

        $photos = new HubPhotos($service->subgraph())->of(self::ids('p1', 'gone', 'p3', 'p4', 'p5'));

        $takenAt = new DateTimeImmutable('2026-05-01T09:00:00Z');
        self::assertEquals([
            'p1' => new Photo(
                HubId::fromTrusted('p1'),
                $takenAt,
                true,
                Position::fromTrusted(10.0, 20.5),
                400,
                300,
                'f1',
                'UklGRg==',
                'c1',
            ),
            'p3' => new Photo(HubId::fromTrusted('p3'), $takenAt, false, null, null, null),
            'p4' => new Photo(HubId::fromTrusted('p4'), $takenAt, true, null, null, null, needsClip: true),
            'p5' => new Photo(HubId::fromTrusted('p5'), $takenAt, true, null, null, null),
        ], $photos);
        self::assertStringContainsString('p1: photo(id: "gone")', $service->query(0));
    }

    public function testManyAreAskedForInParts(): void
    {
        $ids = self::ids(...array_map(static fn (int $n): string => "p$n", range(1, 60)));
        $asked = ['makeLargePictures' => ['photos' => [], 'userErrors' => []]];
        $service = new FakeService([], [], [], [], [], [], $asked, $asked);
        $photos = new HubPhotos($service->subgraph());

        self::assertSame([], $photos->of($ids));
        self::assertSame(6, $service->timesAsked());

        $photos->wantLarge($ids);

        self::assertSame(8, $service->timesAsked());
        self::assertSame(['photoIds' => array_map(
            static fn (int $n): string => "p$n",
            range(51, 60),
        )], $service->variables(7));
    }

    public function testNothingIsAskedForNothing(): void
    {
        $service = new FakeService();
        $photos = new HubPhotos($service->subgraph());

        self::assertSame([], $photos->of([]));
        self::assertSame([], $photos->count([]));
        $photos->wantLarge([]);
        self::assertSame(0, $service->timesAsked());
    }

    public function testLargePicturesThatAreRefused(): void
    {
        $service = new FakeService(['makeLargePictures' => ['userErrors' => [['code' => 'NO_SUCH_PHOTO']]]]);
        $this->expectException(SourceUnavailable::class);

        new HubPhotos($service->subgraph())->wantLarge(self::ids('gone'));
    }

    public function testClipsAreAskedForOfTheVideosAmongThem(): void
    {
        $service = new FakeService(['makeLargePictures' => [
            'photos' => [['id' => 'p1', 'kind' => 'PHOTO'], ['id' => 'p2', 'kind' => 'VIDEO']],
            'userErrors' => [],
        ]], ['makeClips' => ['userErrors' => []]]);

        new HubPhotos($service->subgraph())->wantLarge(self::ids('p1', 'p2'));

        self::assertStringContainsString('makeClips(input: { photoIds: $photoIds })', $service->query(1));
        self::assertSame(['photoIds' => ['p2']], $service->variables(1));
    }

    public function testClipsAlone(): void
    {
        $asked = ['makeClips' => ['userErrors' => []]];
        $service = new FakeService($asked, $asked);

        new HubPhotos($service->subgraph())->wantClips(
            self::ids(...array_map(static fn (int $n): string => "p$n", range(1, 51))),
        );

        self::assertSame(2, $service->timesAsked());
        self::assertSame(['photoIds' => ['p51']], $service->variables(1));
    }

    public function testClipsThatAreRefused(): void
    {
        $service = new FakeService(['makeClips' => ['userErrors' => [['code' => 'NO_SUCH_PHOTO']]]]);
        $this->expectException(SourceUnavailable::class);

        new HubPhotos($service->subgraph())->wantClips(self::ids('gone'));
    }

    public function testAServiceThatIsDown(): void
    {
        $photos = new HubPhotos(FakeService::answering(new MockResponse('', ['http_code' => 502])));
        $this->expectException(SourceUnavailable::class);

        $photos->count([self::day()]);
    }

    private static function day(): Span
    {
        return new Span(new DateTimeImmutable('2026-05-01T00:00:00Z'), new DateTimeImmutable('2026-05-02T00:00:00Z'));
    }

    /** @return list<HubId> */
    private static function ids(string ...$ids): array
    {
        return array_map(HubId::fromTrusted(...), array_values($ids));
    }

    /** @return array<string, mixed> */
    private static function photo(string $id): array
    {
        return [
            'id' => $id,
            'takenAt' => '2026-05-01T09:00:00.000Z',
            'kind' => 'PHOTO',
            'position' => null,
            'width' => null,
            'height' => null,
        ];
    }
}
