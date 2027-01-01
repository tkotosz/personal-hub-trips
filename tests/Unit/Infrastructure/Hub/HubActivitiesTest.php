<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\Sky;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Weather;
use App\Infrastructure\Hub\HubActivities;
use App\Tests\Support\FakeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The activities read from the answers of their service. */
final class HubActivitiesTest extends TestCase
{
    public function testThoseOfATimePageByPageTheFirstOneFirst(): void
    {
        $bare = [
            'sport' => 'cycling',
            'name' => 'Ride',
            'startedAt' => '2026-05-01T18:00:00.000Z',
            'durationSeconds' => 600,
            'distanceMeters' => 4000,
            'elevationGainMeters' => null,
            'route' => null,
            'weather' => null,
        ];
        $service = new FakeService(
            ['activities' => [
                'nodes' => [['id' => 'a3', ...$bare], ['id' => 'a2', ...$bare]],
                'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'next'],
            ]],
            ['activities' => [
                'nodes' => [[
                    'id' => 'a1',
                    'sport' => 'hiking',
                    'name' => 'Over Blue Hill',
                    'startedAt' => '2026-05-01T09:00:00.000Z',
                    'durationSeconds' => 7200,
                    'distanceMeters' => 9000.5,
                    'elevationGainMeters' => 400,
                    'route' => ['_p~iF~ps|U_ulLnnqC'],
                    'weather' => [
                        'temperatureCelsius' => 14,
                        'lowestCelsius' => 10.5,
                        'highestCelsius' => 16.5,
                        'feelsLikeCelsius' => 12,
                        'sky' => 'PURPLE',
                        'daylight' => true,
                        'wind' => ['metersPerSecond' => 4, 'gustsMetersPerSecond' => 9.5, 'directionDegrees' => 270],
                    ],
                ]],
                'pageInfo' => ['hasNextPage' => false, 'endCursor' => 'last'],
            ]],
        );
        $explore = new FakeService(['placesReached' => ['activities' => [
            ['id' => 'a1', 'towns' => [
                ['isFirst' => true, 'town' => ['id' => 'relation/1', 'name' => 'Northtown', 'country' => 'XW']],
            ], 'summits' => [['isFirst' => false, 'summit' => [
                'id' => 'node/1',
                'name' => 'Low Gap',
                'kind' => 'PASS',
                'elevationMeters' => null,
                'latitude' => 10.5,
                'longitude' => 20,
            ]]]],
            ['id' => 'a3', 'towns' => [], 'summits' => []],
        ]]]);

        $activities = new HubActivities($service->subgraph(), $explore->subgraph())->in(new Span(
            new DateTimeImmutable('2026-05-01T00:00:00+01:00'),
            new DateTimeImmutable('2026-05-02T00:00:00+01:00'),
        ));

        self::assertSame(['a1', 'a2', 'a3'], array_map(
            static fn (Activity $activity): string => $activity->id->asString(),
            $activities,
        ));
        self::assertEquals(new Activity(
            HubId::fromTrusted('a1'),
            'hiking',
            'Over Blue Hill',
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            7200,
            9000.5,
            400.0,
            ['_p~iF~ps|U_ulLnnqC'],
            new Weather(14.0, 10.5, 16.5, 12.0, Sky::Unknown, true, 4.0, 9.5, 270),
            [new TownReached('relation/1', 'Northtown', 'XW', true)],
            [new SummitReached('node/1', 'Low Gap', true, null, Position::fromTrusted(10.5, 20.0), false)],
        ), $activities[0]);
        self::assertSame(['ids' => ['a3', 'a2', 'a1']], $explore->variables(0));
        self::assertSame([], $activities[1]->towns, 'explore has not looked it up yet');
        self::assertSame([], $activities[1]->summits);
        self::assertNull($activities[1]->weather);
        self::assertSame([], $activities[1]->route);
        self::assertSame(
            ['from' => '2026-04-30T23:00:00.000Z', 'to' => '2026-05-01T23:00:00.000Z', 'after' => 'next'],
            $service->variables(1),
        );
        self::assertStringContainsString('Bearer secret', $service->headers(0));
    }

    public function testAllOfThemWithoutTheirPlacesTheFirstOneFirst(): void
    {
        $ride = [
            'sport' => 'cycling',
            'name' => 'Ride',
            'startedAt' => '2026-05-02T09:00:00.000Z',
            'durationSeconds' => 600,
            'distanceMeters' => 4000,
            'elevationGainMeters' => 20,
        ];
        $service = new FakeService(['activityOverview' => [
            [
                'id' => 'a2',
                ...$ride,
                'endedAt' => '2026-05-02T09:30:00.000Z',
                'route' => ['_p~iF~ps|U_ulLnnqC'],
                'isOffSite' => true,
            ],
            ['id' => 'a1', ...$ride, 'endedAt' => null, 'route' => null, 'isOffSite' => false],
        ]]);
        $explore = new FakeService();

        $all = new HubActivities($service->subgraph(), $explore->subgraph())->all();

        self::assertCount(2, $all);
        self::assertSame(['a1', 'a2'], [$all[0]->id->asString(), $all[1]->id->asString()]);
        self::assertSame([[], ['_p~iF~ps|U_ulLnnqC']], [$all[0]->route, $all[1]->route]);
        self::assertSame(20.0, $all[1]->elevationGainMeters);
        self::assertNull($all[0]->endedAt, 'its file was not read yet');
        self::assertEquals(new DateTimeImmutable('2026-05-02T09:30:00Z'), $all[1]->endedAt);
        self::assertSame([false, true], [$all[0]->isOffSite, $all[1]->isOffSite]);
        self::assertSame(0, $explore->timesAsked());
    }

    public function testTheirPlaces(): void
    {
        $explore = new FakeService(['placesReached' => ['activities' => [
            ['id' => 'a1', 'towns' => [
                ['isFirst' => true, 'town' => ['id' => 'relation/1', 'name' => 'Northtown', 'country' => 'XW']],
            ], 'summits' => [
                ['isFirst' => false, 'summit' => [
                    'id' => 'node/1',
                    'name' => 'Low Gap',
                    'kind' => 'PASS',
                    'elevationMeters' => 410,
                    'latitude' => 10.5,
                    'longitude' => 20,
                ]],
            ]],
        ]]]);
        $activities = new HubActivities(new FakeService()->subgraph(), $explore->subgraph());
        $walk = static fn (string $id): Activity => new Activity(
            HubId::fromTrusted($id),
            'hiking',
            'Walk',
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            600,
            4000.0,
            null,
            [],
            null,
            [],
            [],
        );

        $found = $activities->withPlaces([$walk('a1'), $walk('a2')]);

        self::assertEquals([
            $walk('a1')->reaching(
                [new TownReached('relation/1', 'Northtown', 'XW', true)],
                [new SummitReached('node/1', 'Low Gap', true, 410, Position::fromTrusted(10.5, 20.0), false)],
            ),
            $walk('a2'),
        ], $found);
        self::assertSame(['ids' => ['a1', 'a2']], $explore->variables(0));
        self::assertSame([], $activities->withPlaces([]));
        self::assertSame(1, $explore->timesAsked());
    }

    public function testAServiceThatGivesSomethingElse(): void
    {
        $this->expectException(SourceUnavailable::class);

        new HubActivities(
            new FakeService(['activityOverview' => [['id' => 'a1']]])->subgraph(),
            new FakeService()->subgraph(),
        )->all();
    }

    public function testRecordings(): void
    {
        $point = static fn (string $time, ?float $latitude, ?float $elevation): array => [
            'time' => "2026-05-01T$time:00.000Z",
            'latitude' => $latitude,
            'longitude' => $latitude,
            'elevationMeters' => $elevation,
        ];
        $service = new FakeService(
            ['activity' => ['filePath' => 'activities/a1.fit', 'track' => ['points' => [
                $point('09:00', 10, 100),
                $point('09:30', null, null),
                $point('10:00', 11, 200),
            ]]]],
            ['activity' => ['filePath' => null, 'track' => null]],
        );
        $ids = array_map(HubId::fromTrusted(...), ['a1', 'a2']);

        $recordings = new HubActivities($service->subgraph(), new FakeService()->subgraph())->recordings($ids);

        self::assertCount(2, $recordings['a1']->places ?? []);
        self::assertSame(200, $recordings['a1']->heights[495] ?? null);
        self::assertEquals(Recording::of([]), $recordings['a2'] ?? null, 'it was written in by hand');
        self::assertSame(['id' => 'a1'], $service->variables(0));
    }

    public function testARecordingThatCanNotBeReadIsLeftOut(): void
    {
        $service = new FakeService(
            ['activity' => ['filePath' => 'activities/a1.fit', 'track' => ['points' => [['time' => 1]]]]],
            ['activity' => ['filePath' => null, 'track' => null]],
            // the service gives no error when the file is out of reach, or is none
            ['activity' => ['filePath' => 'activities/a3.fit', 'track' => null]],
            ['activity' => null],
        );
        $ids = array_map(HubId::fromTrusted(...), ['a1', 'a2', 'a3', 'a4']);

        $activities = new HubActivities($service->subgraph(), new FakeService()->subgraph());
        self::assertSame(['a2'], array_keys($activities->recordings($ids)));

        $down = FakeService::answering(new MockResponse('', ['http_code' => 502]));
        self::assertSame([], new HubActivities($down, $down)->recordings([$ids[0]]));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'down' => [new MockResponse('', ['http_code' => 502])];
        yield 'an error' => [new MockResponse('{"errors": [{"message": "No"}], "data": null}')];
        yield 'something else' => [new MockResponse('{"data": {"activities": {"nodes": [{"id": 1}]}}}')];
    }

    public function testExploreIsNotAskedAboutNoActivities(): void
    {
        $service = new FakeService(['activities' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]);
        $explore = new FakeService();

        self::assertSame([], new HubActivities($service->subgraph(), $explore->subgraph())->in(self::day()));
        self::assertSame(0, $explore->timesAsked());
    }

    #[DataProvider('failures')]
    public function testWithoutThePlacesItIsUnavailable(MockResponse $answer): void
    {
        $service = new FakeService(['activities' => [
            'nodes' => [['id' => 'a1']],
            'pageInfo' => ['hasNextPage' => false],
        ]]);
        $activities = new HubActivities($service->subgraph(), FakeService::answering($answer));
        $this->expectException(SourceUnavailable::class);

        $activities->in(self::day());
    }

    #[DataProvider('failures')]
    public function testAnAnswerThatIsNoneIsUnavailable(MockResponse $answer): void
    {
        $activities = new HubActivities(FakeService::answering($answer), new FakeService()->subgraph());
        $this->expectException(SourceUnavailable::class);

        $activities->in(self::day());
    }

    private static function day(): Span
    {
        return new Span(new DateTimeImmutable('2026-05-01'), new DateTimeImmutable('2026-05-02'));
    }
}
