<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\SiteLakeCopy;
use App\Application\SiteLakeParts;
use App\Application\SiteLakesCopy;
use App\Application\SiteTrailCopy;
use App\Application\SiteTripCopy;
use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lap;
use App\Domain\LapFinder;
use App\Domain\Name;
use App\Domain\Photo;
use App\Domain\PickedPhotos;
use App\Domain\Position;
use App\Domain\PublicCopy;
use App\Domain\SiteLakeList;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\Sky;
use App\Domain\Weather;
use App\Domain\Words;
use App\Tests\Support\InventedLake;
use App\Tests\Support\InventedLap;
use App\Tests\Support\InventedSite;
use App\Tests\Support\InventedTrail;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

use function Safe\json_encode;

/** Every field visitors of the owner's site get is listed here: one that is added has to be added here, on purpose. */
final class SiteCopiesTest extends TestCase
{
    private const array PICTURE = ['name', 'hasLarge', 'width', 'height'];
    private const array PHOTO = [
        'id', 'isVideo', 'hasClip', 'caption', 'position.latitude', 'position.longitude', 'picture.name',
        'picture.hasLarge', 'picture.width', 'picture.height',
    ];
    private const array PLACES = [
        'towns.name', 'towns.isFirst', 'summits.name', 'summits.isPass', 'summits.elevationMeters', 'summits.latitude',
        'summits.longitude', 'summits.isFirst',
    ];
    private const array CARD = [
        'kind', 'state', 'name', 'text', 'from', 'to', 'dayCount', 'distanceMeters', 'doneMeters',
        'elevationGainMeters', 'done', 'ahead',
    ];
    private const array TRAIL_CARD = [
        'officialMeters', 'doneStageCount', 'stampCount', 'passedStampCount', 'stages.number', 'stages.distanceMeters',
        'stages.isDone', 'stages.doneShares', 'heights', 'next.number', 'next.name', 'next.distanceMeters',
        'next.climbMeters', 'lastOuting.name', 'lastOuting.day',
    ];
    private const array TRIP = [
        'state', 'name', 'text', 'from', 'to', 'distanceMeters', 'durationSeconds', 'elevationGainMeters',
        'elevationLossMeters', 'newTownCount', 'newSummitCount',
    ];
    private const array DAY = [
        'number', 'day', 'title', 'note', 'sport', 'distanceMeters', 'durationSeconds', 'elevationGainMeters',
        'elevationLossMeters', 'activities.sport', 'activities.name', 'activities.distanceMeters',
        'activities.durationSeconds', 'activities.route', 'activities.heights',
        'weather.temperatureCelsius', 'weather.lowestCelsius', 'weather.highestCelsius', 'weather.sky',
        'weather.daylight', 'weather.windMetersPerSecond', 'weather.gustsMetersPerSecond',
        'weather.windDirectionDegrees', 'mainPhotoId',
    ];
    private const array TRAIL = [
        'kind', 'state', 'name', 'text', 'source.name', 'source.url', 'distanceMeters', 'officialMeters', 'doneMeters',
        'stages.number', 'stages.name', 'stages.distanceMeters', 'stages.climbMeters', 'stages.isDone',
        'stages.doneParts.from', 'stages.doneParts.to', 'stages.route', 'stages.heights',
        'stamps.name', 'stamps.latitude', 'stamps.longitude', 'stamps.stage', 'stamps.alongMeters', 'stamps.passedOn',
    ];
    private const array OUTING = [
        'number', 'day', 'name', 'sport', 'distanceMeters', 'durationSeconds', 'elevationGainMeters', 'note', 'stages',
        'onTrailMeters', 'photos.stage', 'photos.alongMeters', 'mainPhotoId',
    ];
    private const array LAKE = [
        'name', 'loopMeters', 'outline', 'way', 'sums.count', 'sums.distanceMeters', 'sums.durationSeconds',
        'sums.fastestSeconds', 'sums.elevationGainMeters', 'sums.firstFrom', 'sums.firstTo', 'sums.lastTo',
        'sums.rideMeters',
    ];
    private const array LAP = [
        'name', 'from', 'to', 'dayCount', 'distanceMeters', 'durationSeconds', 'elevationGainMeters', 'rideMeters',
        'isFastest', 'notFastestBecause', 'route',
    ];

    public function testTheFieldsOfATripAndNoOther(): void
    {
        $copy = self::ofTrip();

        self::assertSame(self::sorted([
            ...self::CARD,
            'trail',
            ...self::within('cover', self::PICTURE),
        ]), self::fields(self::cardOf($copy)));
        self::assertSame(self::sorted([
            ...self::TRIP,
            ...self::within('cover', self::PHOTO),
            ...self::within('days', [...self::DAY, ...self::PLACES, ...self::within('photos', self::PHOTO)]),
        ]), self::fields($copy->content));
    }

    public function testWhatATripOfOneDayTellsBesides(): void
    {
        $longer = self::ofTrip();
        $copy = self::ofOneDay();

        self::assertSame(['heights'], self::more(self::cardOf($longer), self::cardOf($copy)));
        self::assertSame([
            'days.activities.endedAt', 'days.activities.startedAt', 'days.photos.alongMeters', 'days.photos.takenAt',
            'timeZone',
        ], self::more($longer->content, $copy->content));
        self::assertSame('Europe/London', $copy->content['timeZone']);
        $day = self::listOf($copy->content, 'days')[0];
        $activity = self::listOf($day, 'activities')[0];
        self::assertSame(
            ['2026-05-01T07:15Z', '2026-05-01T09:15Z'],
            [$activity['startedAt'], $activity['endedAt']],
        );
        self::assertSame(
            [['2026-05-01T07:15Z', 3000.0], ['2026-05-01T07:16Z', 3000.0]],
            array_map(
                static fn (array $photo): array => [$photo['takenAt'], $photo['alongMeters']],
                self::listOf($day, 'photos'),
            ),
        );
        self::assertIsArray($activity['heights']);
        self::assertCount(496, $activity['heights']);
        $activity = self::listOf(self::listOf($longer->content, 'days')[0], 'activities')[0];
        self::assertIsArray($activity['heights']);
        self::assertCount(100, $activity['heights']);
    }

    public function testATripOfTwoDaysTellsNoTimesWhileOneOfThemIsOver(): void
    {
        $one = self::tripAt('2026-05-02T23:00:00Z');
        self::assertNotNull($one);

        self::assertSame([], self::more(self::cardOf(self::ofTrip()), self::cardOf($one)));
        self::assertSame([], self::more(self::ofTrip()->content, $one->content));
    }

    public function testTheTimesAreToTheMinuteAndAnUnknownEndIsNotSaid(): void
    {
        [$walk] = InventedSite::source(1)->activities;
        $at = static fn (string $start, ?string $end): Activity => new Activity(
            $walk->id,
            $walk->sport,
            $walk->name,
            self::time($start),
            $walk->durationSeconds,
            $walk->distanceMeters,
            null,
            [],
            null,
            [],
            [],
            $end === null ? null : self::time($end),
        );
        $times = static function (Activity $activity): array {
            $activities = self::listOf(self::listOf(self::ofOneDay(new SiteSource([$activity], [], []))
                ->content, 'days')[0], 'activities');

            return [$activities[0]['startedAt'], $activities[0]['endedAt']];
        };

        self::assertSame(
            ['2026-05-01T07:15Z', '2026-05-01T17:02Z'],
            $times($at('2026-05-01T08:15:59+01:00', '2026-05-01T18:02:59+01:00')),
        );
        self::assertSame(['2026-05-01T07:15Z', null], $times($at('2026-05-01T07:15:00Z', null)));
    }

    /** @return iterable<string, array{array<string, array{float, list<int>}>, ?array<int, int>}> */
    public static function daysOnACard(): iterable
    {
        yield 'one activity' => [['a' => [20_000.0, [100, 100, 400]]], [0 => 100, 49 => 100, 99 => 400]];
        yield 'two, as wide as each was long' => [
            ['a' => [66_000.0, [100, 100]], 'b' => [33_000.0, [200, 530]]],
            [0 => 100, 65 => 100, 67 => 210, 82 => 360, 99 => 530],
        ];
        yield 'one that went nowhere' => [
            ['a' => [99_000.0, [0, 990]], 'b' => [0.0, []]],
            [0 => 0, 33 => 330, 99 => 990],
        ];
        yield 'one without heights' => [['a' => [66_000.0, [100, 100]], 'b' => [33_000.0, []]], null];
        yield 'none that went anywhere' => [['a' => [0.0, []]], null];
        yield 'no activity' => [[], null];
    }

    /**
     * @param array<string, array{float, list<int>}> $activities how far each went, and its heights
     * @param ?array<int, int> $expected some of them, by their number
     */
    #[DataProvider('daysOnACard')]
    public function testTheHeightsOfADayOnItsCard(array $activities, ?array $expected): void
    {
        $source = new SiteSource(array_map(static fn (string $id): Activity => new Activity(
            HubId::fromTrusted($id),
            'hiking',
            'Walk',
            self::time('2026-05-01T09:00:00Z'),
            3600,
            $activities[$id][0],
            null,
            [],
            null,
            [],
            [],
        ), array_keys($activities)), array_column(array_map(
            static fn (string $id): array => [$id, $activities[$id][1]],
            array_keys($activities),
        ), 1, 0), []);

        $heights = self::cardOf(self::ofOneDay($source))['heights'];

        if ($expected === null) {
            self::assertNull($heights);

            return;
        }
        self::assertIsArray($heights);
        self::assertCount(100, $heights);
        self::assertSame($expected, array_intersect_key($heights, $expected));
    }

    public function testWhatWasOnTheWayOfAnActivityTakenAwayIsNotAlongTheWay(): void
    {
        $trip = InventedSite::trip(1)->without(HubId::fromTrusted('secret-activity-0'));
        $copy = SiteTripCopy::of($trip, InventedSite::page($trip), InventedSite::source(1), InventedSite::later());

        self::assertNotNull($copy);
        $photos = self::listOf(self::listOf($copy->content, 'days')[0], 'photos');
        self::assertSame([null, null], array_column($photos, 'alongMeters'));
    }

    public function testTheFieldsOfATrailAndNoOther(): void
    {
        $copy = self::ofTrail();

        self::assertSame(self::sorted([
            ...self::CARD,
            ...self::within('trail', [...self::TRAIL_CARD, ...self::within('lastOuting.picture', self::PICTURE)]),
            ...self::within('cover', self::PICTURE),
        ]), self::fields(self::cardOf($copy)));
        self::assertSame(self::sorted([
            ...self::TRAIL,
            ...self::within('cover', self::PHOTO),
            ...self::within('outings', [
                ...self::OUTING,
                ...self::PLACES,
                ...self::within('photos.photo', self::PHOTO),
            ]),
        ]), self::fields($copy->content));
    }

    public function testTheFieldsOfALakeAndNoOther(): void
    {
        $copy = self::ofLake();

        self::assertSame([null, null], [$copy->card, $copy->position], 'it is in no list of adventures');
        self::assertSame(self::sorted([
            'kind',
            'text',
            ...self::LAKE,
            ...self::within('cover', self::PHOTO),
            ...self::within('laps', [...self::LAP, ...self::within('photos', self::PHOTO)]),
        ]), self::fields($copy->content));
    }

    public function testTheFieldsOfTheListOfLakesAndNoOther(): void
    {
        $list = self::listOfLakes();

        self::assertSame(
            self::sorted(['title', 'text', ...self::within('lakes', ['id', ...self::LAKE])]),
            self::fields($list),
        );
        // where its page is, is looked up with the id; it goes no further (PublicGraphQLTest)
        self::assertSame(InventedSite::lake()->id->asString(), self::listOf($list, 'lakes')[0]['id']);
        $id = InventedSite::lake()->id->asString();
        self::assertSaysNothingOfTheHub(str_replace("\"id\":\"$id\"", '', json_encode($list)), $id);
    }

    public function testALakeWithoutAPageOfItsOwnHasNone(): void
    {
        $lake = InventedSite::lake();
        $lake = new Lake(
            $lake->id,
            $lake->name,
            $lake->loopMeters,
            $lake->zone,
            $lake->text,
            false,
            $lake->spot,
            $lake->outline,
            $lake->way,
            $lake->createdAt,
            $lake->laps,
        );

        self::assertNull(SiteLakeCopy::of(
            $lake,
            InventedSite::page($lake),
            InventedSite::lakeSource(),
            new LapFinder(),
            InventedSite::later(),
        ));
    }

    public function testWhatALakeSaysComesFromTheLapsVisitorsMaySee(): void
    {
        $copy = self::ofLake();

        self::assertSame(['Fog', 'Walk 1'], array_column(self::listOf($copy->content, 'laps'), 'name'));
        self::assertSame([false, true], array_column(self::listOf($copy->content, 'laps'), 'isFastest'));
        self::assertSame(
            ['The gate was closed', null],
            array_column(self::listOf($copy->content, 'laps'), 'notFastestBecause'),
        );
        foreach ([$copy->content, self::listOf(self::listOfLakes(), 'lakes')[0]] as $lake) {
            self::assertSame([
                'count' => 2,
                'distanceMeters' => 20_000.0,
                'durationSeconds' => 14_400,
                'fastestSeconds' => 7200,
                'elevationGainMeters' => 310.0,
                'firstFrom' => '2026-05-01',
                'firstTo' => '2026-05-01',
                'lastTo' => '2026-05-02',
                'rideMeters' => null,
            ], $lake['sums']);
        }

        // the second lap ends in London at 23:00 of Greenwich, and is a day old a day later
        $one = self::lakeAt('2026-05-03T22:59:59Z');
        self::assertNotNull($one);
        self::assertSame(['Fog'], array_column(self::listOf($one->content, 'laps'), 'name'));
        self::assertStringNotContainsString('2026-05-02', json_encode($one->content));
        self::assertCount(2, $one->pictures);
        self::assertNull(self::lakeAt('2026-05-02T22:59:59Z'));
    }

    /** Of a longer ride visitors see only the part around the lake: a photo must not say where it came from. */
    public function testAPhotoFromTheRestOfALongerRideDoesNotSayWhereItWasTaken(): void
    {
        $ride = InventedLap::ride(
            'far',
            'From home',
            '2026-07-01T07:00:00Z',
            150,
            43,
            'around the lake, from a door far away',
        );
        $ids = ['door', 'lake', 'bridge'];
        $photos = array_map(static fn (string $id, Position $place): Photo => new Photo(
            HubId::fromTrusted($id),
            $ride->startedAt,
            false,
            $place,
            400,
            300,
            thumbnail: base64_encode("small $id"),
        ), $ids, [
            Position::fromTrusted(9.86, 20.01),
            Position::fromTrusted(9.9973, 20.01),
            // 260 meters from the way, and not on the water
            Position::fromTrusted(9.99495, 20.01),
        ]);
        $chosen = PickedPhotos::chosen(array_map(HubId::fromTrusted(...), $ids));
        self::assertInstanceOf(PickedPhotos::class, $chosen);
        $places = static function (bool $isPart) use ($ride, $ids, $photos, $chosen): array {
            $lake = InventedLake::with(InventedLake::lap('far')->asPart($isPart)->showing($chosen));
            $loop = $isPart ? $lake : InventedLake::named('Mirror Lake', 43_000, ...$lake->laps);
            $source = new SiteSource([$ride], [], array_combine($ids, $photos));
            $copy = SiteLakeCopy::of($loop, InventedSite::page($lake), $source, new LapFinder(), InventedSite::later());
            self::assertNotNull($copy);
            self::assertCount(3, $copy->pictures);
            if ($isPart) {
                self::assertStringNotContainsString('9.86', json_encode([$copy->content, $copy->cover]));
            }

            return array_map(
                static fn (array $photo): bool => $photo['position'] !== null,
                self::listOf(self::listOf($copy->content, 'laps')[0], 'photos'),
            );
        };

        self::assertSame([false, true, false], $places(true));
        self::assertSame([true, true, true], $places(false), 'of a whole ride all of the way is there');
    }

    public function testThePhotosOfALapAreThoseTheOwnerChose(): void
    {
        $lake = InventedSite::lake();
        $suggested = array_map(
            static fn (Lap $lap): Lap => $lap->showing(PickedPhotos::suggested($lap->photos->photos ?? [], 2)),
            $lake->laps,
        );
        $copy = SiteLakeCopy::of(
            $lake->withLaps($suggested),
            InventedSite::page($lake),
            InventedSite::lakeSource(),
            new LapFinder(),
            InventedSite::later(),
        );

        self::assertNotNull($copy);
        self::assertSame([[], null], [$copy->pictures, $copy->cover]);
    }

    /** @return iterable<string, array{int, float, float}> loop, a bend that is drawn straight, and one that stays */
    public static function bends(): iterable
    {
        yield 'a small lake' => [4_000, 3.0, 8.0];
        yield 'a middle one' => [80_000, 17.0, 23.0];
        yield 'a large one' => [400_000, 27.0, 33.0];
    }

    #[DataProvider('bends')]
    public function testTheWayIsDrawnAsFinelyAsTheLakeIsLarge(int $loop, float $straight, float $stays): void
    {
        $points = static function (float $bend) use ($loop): int {
            $way = EncodedLine::of([[10.0, 20.0], [10.0 + $bend / 111_195, 20.01], [10.0, 20.02]]);
            $lake = InventedLake::named('Mirror Lake', $loop);
            $lake = new Lake(
                $lake->id,
                $lake->name,
                $loop,
                $lake->zone,
                $lake->text,
                true,
                null,
                $lake->outline,
                [$way],
                $lake->createdAt,
            );
            $drawn = SiteLakeParts::seen($lake, new SiteSource([], [], []), new LapFinder(), InventedSite::later());

            return count(EncodedLine::read(SiteLakeParts::drawing($lake, $drawn)['way'][0]));
        };

        self::assertSame([2, 3], [$points($straight), $points($stays)]);
    }

    public function testTheLapsThemselvesAreAsTheyWereRidden(): void
    {
        $content = self::ofLake()->content;
        $route = self::listOf($content, 'laps')[1]['route'];
        self::assertIsArray($route);
        self::assertIsArray($content['way']);
        self::assertIsString($route[0]);
        self::assertIsString($content['way'][0]);

        self::assertSame([41, 2], [
            count(EncodedLine::read($route[0])),
            count(EncodedLine::read($content['way'][0])),
        ], 'the way is straight: its two ends are enough');
    }

    /** @return array<string, mixed> of a trip or a trail: a lake has none */
    private static function cardOf(PublicCopy $copy): array
    {
        return $copy->card ?? self::fail('It has no card');
    }

    /** @return iterable<string, array{PublicCopy, string}> each with the id of what it is of */
    public static function copies(): iterable
    {
        yield 'a trip' => [self::ofTrip(), InventedSite::trip()->id->asString()];
        yield 'a trail' => [self::ofTrail(), InventedSite::trail()->id->asString()];
        yield 'a lake' => [self::ofLake(), InventedSite::lake()->id->asString()];
    }

    #[DataProvider('copies')]
    public function testNothingInItLeadsBackToTheHubOrSaysWhen(PublicCopy $copy, string $id): void
    {
        self::assertSaysNothingOfTheHub(
            json_encode([$copy->card, $copy->content, array_keys($copy->pictures)]),
            $id,
        );
    }

    private static function assertSaysNothingOfTheHub(string $all, string $id): void
    {
        self::assertStringNotContainsString('secret', $all, 'ids, files, what was left out, the country of a town');
        self::assertStringNotContainsString($id, $all);
        self::assertStringNotContainsString('-77', $all, 'what it felt like');
        self::assertDoesNotMatchRegularExpression('/\d\d:\d\d/', $all, 'the time of a clock');
        self::assertStringNotContainsString('T07', $all);
        self::assertStringNotContainsString('London', $all);
    }

    #[DataProvider('copies')]
    public function testItsPicturesAreThoseInIt(PublicCopy $copy, string $id): void
    {
        self::assertStringNotContainsString($id, implode(' ', array_keys($copy->pictures)));
        self::assertCount(4, $copy->pictures);
        $all = json_encode([$copy->card, $copy->content]);
        foreach (array_keys($copy->pictures) as $name) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $name);
            self::assertStringContainsString($name, $all);
        }
    }

    public function testTheMainPhotosAreNamedAsThePhotosAre(): void
    {
        $day = self::listOf(self::ofTrip()->content, 'days')[1];
        self::assertSame($day['mainPhotoId'], self::listOf($day, 'photos')[1]['id']);

        $outing = self::listOf(self::ofTrail()->content, 'outings')[1];
        $photo = self::listOf($outing, 'photos')[1]['photo'];
        self::assertIsArray($photo);
        self::assertSame($outing['mainPhotoId'], $photo['id']);
    }

    public function testAnotherKeyGivesThePicturesOtherNames(): void
    {
        $trip = InventedSite::trip();

        self::assertSame([], array_intersect_key(
            self::ofTrip()->pictures,
            self::ofTrip(InventedSite::page($trip, key: 'another'))->pictures,
        ));
    }

    public function testTheWeatherIsRoundedAsItSaysAtWhichHoursItWas(): void
    {
        $weather = self::listOf(self::ofTrip()->content, 'days')[0]['weather'];

        self::assertSame([
            'temperatureCelsius' => 18.0,
            'lowestCelsius' => 0.0,
            'highestCelsius' => 22.0,
            'sky' => 'CLEAR',
            'daylight' => true,
            'windMetersPerSecond' => 3.0,
            'gustsMetersPerSecond' => 10.0,
            'windDirectionDegrees' => 225,
        ], $weather);
        self::assertStringNotContainsString('-0', json_encode($weather));
    }

    /** @return iterable<string, array{int, int}> */
    public static function directions(): iterable
    {
        yield 'north' => [22, 0];
        yield 'northeast' => [23, 45];
        yield 'northwest' => [337, 315];
        yield 'north again' => [338, 0];
        yield 'all around' => [360, 0];
    }

    #[DataProvider('directions')]
    public function testTheWindComesFromOneOfEightDirections(int $degrees, int $rounded): void
    {
        $trip = InventedSite::trip();
        $wind = new Weather(18.0, 12.0, 21.0, 17.0, Sky::Clear, true, 3.0, 5.0, $degrees);
        $activities = array_map(static fn (Activity $walk): Activity => new Activity(
            $walk->id,
            $walk->sport,
            $walk->name,
            $walk->startedAt,
            $walk->durationSeconds,
            $walk->distanceMeters,
            null,
            [],
            $wind,
            [],
            [],
            $walk->endedAt,
        ), InventedSite::source()->activities);
        $source = new SiteSource($activities, [], []);
        $copy = SiteTripCopy::of($trip, InventedSite::page($trip), $source, InventedSite::later());

        self::assertNotNull($copy);
        $weather = self::listOf($copy->content, 'days')[0]['weather'];
        self::assertIsArray($weather);
        self::assertSame($rounded, $weather['windDirectionDegrees']);
    }

    public function testWithoutTheNotes(): void
    {
        $trip = self::ofTrip(InventedSite::page(InventedSite::trip(), withNotes: false));
        $trail = InventedSite::trail();
        $trail = SiteTrailCopy::of(
            $trail,
            InventedSite::line(),
            InventedSite::page($trail, withNotes: false),
            InventedSite::source(),
            InventedSite::later(),
        );

        foreach (['Sun and wind', 'Wind on day', 'From gate to gate', 'Fog on outing'] as $words) {
            self::assertStringNotContainsString($words, json_encode([$trip, $trail]));
        }
        self::assertStringContainsString('Low tide', json_encode($trip), 'what stands under a photo is of the photo');
    }

    public function testThereIsNoTrailWithoutTheOneWhoMadeIt(): void
    {
        $trail = InventedSite::trail();
        $page = InventedSite::page($trail);
        $nobody = new SitePage($page->adventure, $page->slug, true, $page->publishedAt, $page->key, null);
        [$line, $source] = [InventedSite::line(), InventedSite::source()];

        self::assertNull(SiteTrailCopy::of($trail, $line, $nobody, $source, InventedSite::later()));
        self::assertSame(
            ['name' => 'Lantern Club', 'url' => 'https://lanterns.example.org/'],
            self::ofTrail()->content['source'],
        );
    }

    public function testATripUnderWayHasOnlyTheDaysThatWereOverFor24Hours(): void
    {
        // the first day ends in London at 23:00 of Greenwich
        self::assertNull(self::tripAt('2026-05-02T22:59:59Z'));
        $one = self::tripAt('2026-05-02T23:00:00Z');
        self::assertNotNull($one);
        self::assertCount(1, self::listOf($one->content, 'days'));
        $card = self::cardOf($one);
        self::assertSame(['ONGOING', null, 1], [$one->content['state'], $card['to'], $card['dayCount']]);
        self::assertSame([10_000.0, 10_000.0], [$card['distanceMeters'], $one->content['distanceMeters']]);
        self::assertCount(2, $one->pictures);
        self::assertStringNotContainsString('2026-05-02', json_encode([self::cardOf($one), $one->content]));

        $both = self::tripAt('2026-05-03T23:00:00Z');
        self::assertNotNull($both);
        self::assertSame(['FINISHED', '2026-05-02'], [$both->content['state'], $both->content['to']]);
        self::assertGreaterThan($both->position, $one->position, 'one under way comes first');
    }

    public function testATrailIsAsFarAsItsOutingsThatWereOverFor24Hours(): void
    {
        $none = self::trailAt('2026-05-02T22:59:59Z');
        $card = self::cardOf($none);
        self::assertSame(['PLANNED', 0.0], [$none->content['state'], $none->content['doneMeters']]);
        self::assertSame([null, null, 0], [$card['from'], $card['to'], $card['dayCount']]);
        self::assertSame([], self::cardOf($none)['done']);
        self::assertStringNotContainsString('Walk 0', json_encode([self::cardOf($none), $none->content]));

        $one = self::trailAt('2026-05-02T23:00:00Z');
        self::assertSame(['ONGOING', '2026-05-01'], [$one->content['state'], self::cardOf($one)['from']]);
        self::assertNull(self::cardOf($one)['to']);
        self::assertStringNotContainsString('2026-05-02', json_encode([self::cardOf($one), $one->content]));
        self::assertLessThan($one->position, $none->position, 'nothing done of it comes last');
    }

    public function testTheLinesOfACardGoFromEndToEnd(): void
    {
        $trip = self::ofTrip();
        self::assertSame([], self::cardOf($trip)['ahead']);
        // the way is straight: its two ends are enough
        self::assertSame(['0.0 to 10.0', '10.0 to 20.0'], self::kilometers(self::cardOf($trip)['done']));

        $trail = self::ofTrail();
        // its first two stages, and what an outing did of the next one; what is ahead begins there, without a gap
        self::assertSame(['0.0 to 20.1'], self::kilometers(self::cardOf($trail)['done']));
        self::assertSame(['20.1 to 30.0'], self::kilometers(self::cardOf($trail)['ahead']));
    }

    public function testATrailInShort(): void
    {
        $short = self::cardOf(self::ofTrail())['trail'];
        self::assertIsArray($short);

        self::assertSame([2, 3, 2], [$short['doneStageCount'], $short['stampCount'], $short['passedStampCount']]);
        self::assertIsArray($short['heights']);
        self::assertCount(240, $short['heights']);
        self::assertSame([100, 100], [$short['heights'][0], $short['heights'][239]]);
        self::assertGreaterThan(390, max($short['heights']));
        $stages = self::listOf($short, 'stages');
        self::assertSame([0.0, 1.0], $stages[0]['doneShares']);
        self::assertIsArray($stages[2]['doneShares']);
        self::assertCount(2, $stages[2]['doneShares']);
        self::assertLessThan(0.05, $stages[2]['doneShares'][1]);
        self::assertIsArray($short['next']);
        self::assertSame(3, $short['next']['number']);
    }

    private static function ofTrip(?SitePage $page = null): PublicCopy
    {
        $trip = InventedSite::trip();
        $page ??= InventedSite::page($trip);
        $copy = SiteTripCopy::of($trip, $page, InventedSite::source(), InventedSite::later());
        self::assertNotNull($copy);

        return $copy;
    }

    private static function ofOneDay(?SiteSource $source = null): PublicCopy
    {
        $trip = InventedSite::trip(1);
        $source ??= InventedSite::source(1);
        $copy = SiteTripCopy::of($trip, InventedSite::page($trip), $source, InventedSite::later());
        self::assertNotNull($copy);

        return $copy;
    }

    private static function ofTrail(): PublicCopy
    {
        return self::trailAt(InventedSite::later()->format('c'));
    }

    private static function ofLake(): PublicCopy
    {
        $copy = self::lakeAt(InventedSite::later()->format('c'));
        self::assertNotNull($copy);

        return $copy;
    }

    private static function lakeAt(string $time): ?PublicCopy
    {
        $lake = InventedSite::lake();

        return SiteLakeCopy::of(
            $lake,
            InventedSite::page($lake),
            InventedSite::lakeSource(),
            new LapFinder(),
            self::time($time),
        );
    }

    /** @return array<string, mixed> */
    private static function listOfLakes(): array
    {
        $list = SiteLakesCopy::of(
            new SiteLakeList(Name::fromTrusted('Lakes of Northland'), Words::fromTrusted('Ten of them'), true),
            [InventedSite::lake()],
            InventedSite::lakeSource(),
            new LapFinder(),
            InventedSite::later(),
        );
        self::assertNotNull($list);

        return $list;
    }

    private static function tripAt(string $time): ?PublicCopy
    {
        $trip = InventedSite::trip();

        return SiteTripCopy::of($trip, InventedSite::page($trip), InventedSite::source(), self::time($time));
    }

    private static function trailAt(string $time): PublicCopy
    {
        $trail = InventedSite::trail();
        $page = InventedSite::page($trail);
        $copy = SiteTrailCopy::of($trail, InventedSite::line(), $page, InventedSite::source(), self::time($time));
        self::assertNotNull($copy);

        return $copy;
    }

    private static function time(string $time): DateTimeImmutable
    {
        return new SafeDateTimeImmutable($time);
    }

    /**
     * @param array<array-key, mixed> $of
     * @return list<array<array-key, mixed>>
     */
    private static function listOf(array $of, string $name): array
    {
        self::assertIsArray($of[$name]);

        return array_values(array_filter($of[$name], is_array(...)));
    }

    /** @return list<string> where along the invented trail each line begins and ends: it has no other point */
    private static function kilometers(mixed $lines): array
    {
        self::assertIsArray($lines);
        $kilometers = [];
        foreach ($lines as $line) {
            self::assertIsString($line);
            $points = EncodedLine::read($line);
            self::assertCount(2, $points);
            $kilometers[] = implode(' to ', array_map(static fn (array $point): string => sprintf(
                '%.1F',
                10.0 * ($point[1] - 20.0) / (InventedTrail::at(10.0)[1] - 20.0),
            ), $points));
        }

        return $kilometers;
    }

    /**
     * @param array<string> $fields
     * @return list<string>
     */
    private static function within(string $name, array $fields): array
    {
        return array_values(array_map(static fn (string $field): string => "$name.$field", $fields));
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private static function sorted(array $fields): array
    {
        sort($fields);

        return $fields;
    }

    /**
     * @param array<string, mixed> $one
     * @param array<string, mixed> $other
     * @return list<string> the fields only the other has
     */
    private static function more(array $one, array $other): array
    {
        return array_values(array_diff(self::fields($other), self::fields($one)));
    }

    /**
     * @param array<array-key, mixed> $of
     * @return list<string> the names of its values, those in a list without their number
     */
    private static function fields(array $of): array
    {
        $fields = [];
        foreach ($of as $name => $value) {
            // a list of plain values is one field
            $isWithin = is_array($value) && !(array_is_list($value) && !is_array($value[0] ?? null));
            $below = $isWithin ? self::fields($value) : [''];
            foreach ($below as $field) {
                $fields[] = trim((is_int($name) ? '' : $name) . ".$field", '.');
            }
        }

        return self::sorted(array_values(array_unique($fields)));
    }
}
