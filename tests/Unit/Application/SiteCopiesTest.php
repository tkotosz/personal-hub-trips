<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\SiteTrailCopy;
use App\Application\SiteTripCopy;
use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\PublicCopy;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\Sky;
use App\Domain\Weather;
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

    public function testTheFieldsOfATripAndNoOther(): void
    {
        $copy = self::ofTrip();

        self::assertSame(self::sorted([
            ...self::CARD,
            'trail',
            ...self::within('cover', self::PICTURE),
        ]), self::fields($copy->card));
        self::assertSame(self::sorted([
            ...self::TRIP,
            ...self::within('cover', self::PHOTO),
            ...self::within('days', [...self::DAY, ...self::PLACES, ...self::within('photos', self::PHOTO)]),
        ]), self::fields($copy->content));
    }

    public function testTheFieldsOfATrailAndNoOther(): void
    {
        $copy = self::ofTrail();

        self::assertSame(self::sorted([
            ...self::CARD,
            ...self::within('trail', [...self::TRAIL_CARD, ...self::within('lastOuting.picture', self::PICTURE)]),
            ...self::within('cover', self::PICTURE),
        ]), self::fields($copy->card));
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

    /** @return iterable<string, array{PublicCopy, string}> each with the id of what it is of */
    public static function copies(): iterable
    {
        yield 'a trip' => [self::ofTrip(), InventedSite::trip()->id->asString()];
        yield 'a trail' => [self::ofTrail(), InventedSite::trail()->id->asString()];
    }

    #[DataProvider('copies')]
    public function testNothingInItLeadsBackToTheHubOrSaysWhen(PublicCopy $copy, string $id): void
    {
        $all = json_encode([$copy->card, $copy->content, array_keys($copy->pictures)]);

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
        self::assertSame(['ONGOING', null, 1], [$one->content['state'], $one->card['to'], $one->card['dayCount']]);
        self::assertSame([10_000.0, 10_000.0], [$one->card['distanceMeters'], $one->content['distanceMeters']]);
        self::assertCount(2, $one->pictures);
        self::assertStringNotContainsString('2026-05-02', json_encode([$one->card, $one->content]));

        $both = self::tripAt('2026-05-03T23:00:00Z');
        self::assertNotNull($both);
        self::assertSame(['FINISHED', '2026-05-02'], [$both->content['state'], $both->content['to']]);
        self::assertGreaterThan($both->position, $one->position, 'one under way comes first');
    }

    public function testATrailIsAsFarAsItsOutingsThatWereOverFor24Hours(): void
    {
        $none = self::trailAt('2026-05-02T22:59:59Z');
        self::assertSame(['PLANNED', 0.0], [$none->content['state'], $none->content['doneMeters']]);
        self::assertSame([null, null, 0], [$none->card['from'], $none->card['to'], $none->card['dayCount']]);
        self::assertSame([], $none->card['done']);
        self::assertStringNotContainsString('Walk 0', json_encode([$none->card, $none->content]));

        $one = self::trailAt('2026-05-02T23:00:00Z');
        self::assertSame(['ONGOING', '2026-05-01'], [$one->content['state'], $one->card['from']]);
        self::assertNull($one->card['to']);
        self::assertStringNotContainsString('2026-05-02', json_encode([$one->card, $one->content]));
        self::assertLessThan($one->position, $none->position, 'nothing done of it comes last');
    }

    public function testTheLinesOfACardGoFromEndToEnd(): void
    {
        $trip = self::ofTrip();
        self::assertSame([], $trip->card['ahead']);
        // the way is straight: its two ends are enough
        self::assertSame(['0.0 to 10.0', '10.0 to 20.0'], self::kilometers($trip->card['done']));

        $trail = self::ofTrail();
        // its first two stages, and what an outing did of the next one; what is ahead begins there, without a gap
        self::assertSame(['0.0 to 20.1'], self::kilometers($trail->card['done']));
        self::assertSame(['20.1 to 30.0'], self::kilometers($trail->card['ahead']));
    }

    public function testATrailInShort(): void
    {
        $short = self::ofTrail()->card['trail'];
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

    private static function ofTrail(): PublicCopy
    {
        return self::trailAt(InventedSite::later()->format('c'));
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
