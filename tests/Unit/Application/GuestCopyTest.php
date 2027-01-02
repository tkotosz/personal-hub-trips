<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\GuestCopy;
use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Name;
use App\Domain\OnWay;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\Sky;
use App\Domain\SummitReached;
use App\Domain\TimeZone;
use App\Domain\TownReached;
use App\Domain\Trip;
use App\Domain\Uuid;
use App\Domain\Weather;
use App\Domain\Words;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

use function Safe\json_encode;

/** Every field guests get is listed here: one that is added has to be added here too, on purpose. */
final class GuestCopyTest extends TestCase
{
    private const array PHOTO = [
        'id', 'takenAt', 'isVideo', 'hasClip', 'caption', 'position.latitude', 'position.longitude', 'width',
        'height', 'thumbnail', 'large.id',
    ];
    private const array DAY = [
        'number', 'day', 'title', 'note', 'sport', 'distanceMeters', 'durationSeconds', 'elevationGainMeters',
        'elevationLossMeters', 'activities.sport', 'activities.name', 'activities.startedAt',
        'activities.durationSeconds', 'activities.distanceMeters', 'activities.route', 'activities.heights',
        'weather.temperatureCelsius', 'weather.lowestCelsius', 'weather.highestCelsius', 'weather.sky',
        'weather.daylight', 'weather.wind.metersPerSecond', 'weather.wind.gustsMetersPerSecond',
        'weather.wind.directionDegrees',
        'towns.name', 'towns.isFirst',
        'summits.name', 'summits.isPass', 'summits.elevationMeters', 'summits.latitude', 'summits.longitude',
        'summits.isFirst', 'mainPhotoId',
    ];

    public function testTheFieldsGuestsGetAndNoOther(): void
    {
        $expected = [
            'name', 'from', 'to', 'timeZone', 'text', 'distanceMeters', 'elevationGainMeters',
            'elevationLossMeters', 'newTownCount', 'newSummitCount', 'plan',
            ...array_map(static fn (string $field): string => "cover.$field", self::PHOTO),
            ...array_map(static fn (string $field): string => "days.$field", self::DAY),
            ...array_map(static fn (string $field): string => "days.photos.$field", self::PHOTO),
        ];

        $copy = GuestCopy::of(self::shown(), self::share(), null);
        self::assertEqualsCanonicalizing($expected, self::fields($copy->content));
    }

    public function testWhatATripOfOneDayTellsBesides(): void
    {
        $longer = GuestCopy::of(self::shown(), self::share(), null)->content;
        $content = GuestCopy::of(self::shown(days: 1), self::share(), null)->content;

        self::assertSame(
            ['days.activities.endedAt', 'days.photos.alongMeters'],
            array_values(array_diff(self::fields($content), self::fields($longer))),
        );
        self::assertIsArray($content['days']);
        self::assertIsArray($content['days'][0]);
        ['activities' => $activities, 'photos' => $photos] = $content['days'][0];
        self::assertIsArray($activities);
        self::assertSame(['2026-05-01T12:30:00+00:00'], array_column($activities, 'endedAt'));
        self::assertIsArray($photos);
        self::assertSame([15125.0], array_column($photos, 'alongMeters'));
    }

    public function testNothingInItLeadsBackToTheHub(): void
    {
        $copy = GuestCopy::of(self::shown(), self::share(), null);

        $content = json_encode($copy->content);
        $secrets = ['secret-activity', 'secret-photo', 'secret-file', 'secret-clip', 'secret-trip', 'Left out'];
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
        self::assertStringNotContainsString(self::share()->trip->asString(), $content);
        self::assertSame(['secret-file'], array_values($copy->pictures));
        self::assertSame([array_key_first($copy->pictures) => 'secret-clip'], $copy->clips);
        self::assertNotSame(
            array_keys($copy->pictures),
            array_keys(GuestCopy::of(self::shown(), self::share('BBBBBBBBBBBBBBBBBBBBBB'), null)->pictures),
            'at another address a photo has another name',
        );
    }

    public function testWithoutPhotosTheirFilesCanNotBeHadEither(): void
    {
        $share = self::share();
        $without = new Share($share->trip, $share->address, false, true, $share->sharedAt);

        $copy = GuestCopy::of(self::shown(), $without, null);
        self::assertSame([[], []], [$copy->pictures, $copy->clips]);
    }

    public function testTheMainPhotoOfADayIsNamedAsThePhotoIs(): void
    {
        $days = GuestCopy::of(self::shown(), self::share(), null)->content['days'];

        self::assertIsArray($days);
        self::assertIsArray($days[0]);
        self::assertIsArray($days[0]['photos']);
        self::assertSame(array_column($days[0]['photos'], 'id'), [$days[0]['mainPhotoId']]);
    }

    /**
     * @param array<array-key, mixed> $of
     * @return list<string> the names of its values, those in a list without their number
     */
    private static function fields(array $of, string $before = ''): array
    {
        $fields = [];
        foreach ($of as $name => $value) {
            $path = is_int($name) ? $before : ltrim("$before.$name", '.');
            // a list of plain values is one field
            $isWithin = is_array($value) && !(array_is_list($value) && !is_array($value[0] ?? null));
            $fields = [...$fields, ...($isWithin ? self::fields($value, $path) : [$path])];
        }

        return array_values(array_unique($fields));
    }

    private static function share(string $address = 'AAAAAAAAAAAAAAAAAAAAAA'): Share
    {
        return new Share(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000001'),
            ShareAddress::fromTrusted($address),
            true,
            true,
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
        );
    }

    /** @param int $days all but the first one without anything */
    private static function shown(int $days = 2): ShownTrip
    {
        $day = Day::fromTrusted('2026-05-01');
        $zone = TimeZone::fromTrusted('Europe/London');
        $photo = new ShownPhoto(new Photo(
            HubId::fromTrusted('secret-photo'),
            new DateTimeImmutable('2026-05-01T10:00:00Z'),
            true,
            Position::fromTrusted(10.0, 20.0),
            400,
            300,
            'secret-file',
            'UklGRg==',
            'secret-clip',
        ), Words::fromTrusted('Low tide'), Position::fromTrusted(10.0, 20.0), onWay: new OnWay(
            HubId::fromTrusted('secret-activity'),
            0.25,
        ));
        $trip = new Trip(
            self::share()->trip,
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted($day, $days === 1 ? $day : $day->next()),
            $zone,
            Words::fromTrusted('Sun'),
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
        );

        return new ShownTrip($trip, [new ShownDay(
            $day,
            $day->in($zone),
            Words::none(),
            Words::fromTrusted('Wind'),
            [new ShownActivity(self::activity('secret-activity', 'Coast road'), [100, 200])],
            [self::activity('secret-activity-2', 'Left out')],
            [$photo],
            250,
            true,
            $photo->photo->id,
        )], $photo);
    }

    private static function activity(string $id, string $name): Activity
    {
        return new Activity(
            HubId::fromTrusted($id),
            'cycling',
            $name,
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            7200,
            60500.5,
            400.0,
            ['_p~iF~ps|U_ulLnnqC'],
            new Weather(14.0, 10.5, 16.5, 12.0, Sky::HeavyRain, true, 4.0, 9.5, 270),
            [new TownReached('relation/1', 'Northtown', 'XW', true)],
            [new SummitReached('node/1', 'Blue Hill', false, 400, Position::fromTrusted(10.5, 20.5), false)],
            new DateTimeImmutable('2026-05-01T12:30:00Z'),
        );
    }
}
