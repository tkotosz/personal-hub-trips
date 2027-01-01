<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\HubId;
use App\Domain\Photo;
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

        $photos = new HubPhotos($service->subgraph())->in(self::day())->answer();

        self::assertSame(['p1', 'p2'], array_map(static fn (Photo $photo): string => $photo->id->asString(), $photos));
        self::assertSame(
            ['from' => '2026-05-01T00:00:00.000Z', 'to' => '2026-05-02T00:00:00.000Z', 'after' => 'after p2'],
            $service->variables(1),
        );
    }

    public function testHowManyInOneRequest(): void
    {
        $service = new FakeService(['s0' => ['totalCount' => 250], 's1' => ['totalCount' => 0]]);

        self::assertSame([250, 0], new HubPhotos($service->subgraph())->count([self::day(), self::day()])->answer());
        self::assertSame(1, $service->timesAsked());
        self::assertStringContainsString(
            's0: photos(first: 1, filter: { from: "2026-05-01T00:00:00.000Z", to: "2026-05-02T00:00:00.000Z" })',
            $service->query(0),
        );
    }

    public function testAClipIsOnlyNeededWhenNoneWasMade(): void
    {
        $service = new FakeService(['photosById' => [
            [...self::photo('p1'), 'kind' => 'VIDEO', 'clip' => ['id' => 'c1'], 'clipState' => 'READY'],
            [...self::photo('p2'), 'kind' => 'VIDEO', 'clipState' => 'NONE'],
            [...self::photo('p3'), 'kind' => 'VIDEO', 'clipState' => 'FAILED'],
        ]]);

        $photos = new HubPhotos($service->subgraph())->of(self::ids('p1', 'p2', 'p3'))->answer();

        self::assertSame(
            ['p1' => false, 'p2' => true, 'p3' => false],
            array_map(static fn (Photo $photo): bool => $photo->needsClip, $photos),
        );
        self::assertSame('c1', $photos['p1']->clipFile);
    }

    public function testManyAreAskedForInParts(): void
    {
        $ids = self::ids(...array_map(static fn (int $n): string => "p$n", range(1, 401)));
        $none = ['photosById' => []];
        $service = new FakeService($none, $none, $none);

        $asked = new HubPhotos($service->subgraph())->of($ids);

        self::assertSame(3, $service->timesAsked(), 'all of them are on their way before the first is waited for');
        self::assertSame([], $asked->answer());
        self::assertSame(['ids' => ['p401']], $service->variables(2));
        self::assertStringNotContainsString('thumbnail ', $service->query(0));
    }

    public function testThumbnailsAreAskedForAFewAtATime(): void
    {
        $service = new FakeService(
            ['photosById' => [['thumbnail' => 'UklGRg=='], ['thumbnail' => null], null]],
            ['photosById' => [['thumbnail' => 'UklGRh==']]],
        );

        self::assertSame(
            ['p1' => 'UklGRg==', 'p11' => 'UklGRh=='],
            new HubPhotos($service->subgraph())->thumbnails(
                self::ids(...array_map(static fn (int $n): string => "p$n", range(1, 11))),
            ),
        );
        self::assertSame(['ids' => ['p11']], $service->variables(1));
    }

    public function testLargePicturesAreWantedInParts(): void
    {
        $asked = ['makeLargePictures' => ['photos' => [], 'userErrors' => []]];
        $service = new FakeService($asked, $asked);

        new HubPhotos($service->subgraph())->wantLarge(
            self::ids(...array_map(static fn (int $n): string => "p$n", range(1, 51))),
        );

        self::assertSame(2, $service->timesAsked());
        self::assertSame(['photoIds' => ['p51']], $service->variables(1));
    }

    public function testNothingIsAskedForNothing(): void
    {
        $service = new FakeService();
        $photos = new HubPhotos($service->subgraph());

        self::assertSame([], $photos->of([])->answer());
        self::assertSame([], $photos->count([])->answer());
        self::assertSame([], $photos->thumbnails([]));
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

        $photos->count([self::day()])->answer();
    }

    public function testThumbnailsOfAServiceThatIsDown(): void
    {
        $photos = new HubPhotos(FakeService::answering(new MockResponse('', ['http_code' => 502])));
        $this->expectException(SourceUnavailable::class);

        $photos->thumbnails(self::ids('p1'));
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
