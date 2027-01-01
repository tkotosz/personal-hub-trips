<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CaptionPhoto\CaptionPhoto;
use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Application\ChangeDay\ChangeDay;
use App\Application\ChangeDay\Data\DayChange;
use App\Application\ChangeTrip\ChangeTrip;
use App\Application\ChangeTrip\Data\TripChange;
use App\Application\ChooseMainPhoto\ChooseMainPhoto;
use App\Application\ChooseMainPhoto\Data\MainPhoto;
use App\Application\ChoosePhotos\ChoosePhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Application\LeaveOutActivity\LeaveOutActivity;
use App\Application\RemoveTrip\Data\RemovedTrip;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Application\RemoveTrip\RemoveTrip;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShareTrip\ShareTrip;
use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Application\ShowTrips\ReadModel\ListedTrip;
use App\Application\ShowTrips\ReadModel\ListedTrips;
use App\Application\ShowTrips\ShowTrips;
use App\Application\StopSharing\Data\TripToHide;
use App\Application\StopSharing\StopSharing;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\OnWay;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\Photos;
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
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The GraphQL endpoint on requests, stand-ins in place of its use cases: the translation both ways. */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string ID = '0198c2a0-0000-4000-8000-000000000001';

    private const string PHOTO = '{ id takenAt isVideo caption position { latitude longitude } alongMeters width height'
        . ' thumbnailPath large { id } clip { id } }';
    private const string PAGE = '{ trip(id: "x") { id name from to timeZone text cover { id } distanceMeters'
        . ' durationSeconds elevationGainMeters elevationLossMeters newTownCount newSummitCount'
        . ' days { number day startsAt endsAt title ownTitle note sport distanceMeters durationSeconds'
        . ' elevationGainMeters elevationLossMeters photoCount arePhotosChosen mainPhotoId'
        . ' activities { id sport name startedAt endedAt durationSeconds distanceMeters elevationGainMeters'
        . ' elevationLossMeters route heights }'
        . ' leftOut { id sport name distanceMeters }'
        . ' weather { temperatureCelsius lowestCelsius highestCelsius feelsLikeCelsius sky daylight'
        . ' wind { metersPerSecond gustsMetersPerSecond directionDegrees } }'
        . ' towns { name country isFirst } summits { name isPass elevationMeters latitude longitude isFirst }'
        . ' photos ' . self::PHOTO . ' } } }';

    public function testTheTrips(): void
    {
        $show = StandIn::giving(new ListedTrips([
            new ListedTrip(self::trip(), self::photo()->photo, true),
            new ListedTrip(self::trip(), null, false),
        ]));

        self::assertSame(['data' => ['trips' => [
            [
                'id' => self::ID,
                'name' => 'Silver Coast',
                'from' => '2026-05-01',
                'to' => '2026-05-02',
                'cover' => ['thumbnailPath' => '/thumbnails/t1.webp', 'large' => ['id' => 'f1']],
                'isShared' => true,
            ],
            [
                'id' => self::ID,
                'name' => 'Silver Coast',
                'from' => '2026-05-01',
                'to' => '2026-05-02',
                'cover' => null,
                'isShared' => false,
            ],
        ]]], self::ask(
            '{ trips { id name from to cover { thumbnailPath large { id } } isShared } }',
            [ShowTrips::class => $show],
        ));
    }

    public function testThePageOfATrip(): void
    {
        $show = StandIn::giving(self::shown());

        $answer = self::ask(self::PAGE, [ShowTrip::class => $show]);

        self::assertEquals(new TripQuery('x'), $show->received());
        self::assertSame(['data' => ['trip' => [
            'id' => self::ID,
            'name' => 'Silver Coast',
            'from' => '2026-05-01',
            'to' => '2026-05-02',
            'timeZone' => 'Europe/London',
            'text' => 'Two days of sun',
            'cover' => ['id' => 'p1'],
            'distanceMeters' => 60500.5,
            'durationSeconds' => 7200,
            'elevationGainMeters' => 400,
            'elevationLossMeters' => 300,
            'newTownCount' => 1,
            'newSummitCount' => 0,
            'days' => [[
                'number' => 1,
                'day' => '2026-05-01',
                'startsAt' => '2026-04-30T23:00:00.000Z',
                'endsAt' => '2026-05-01T23:00:00.000Z',
                'title' => 'The sea',
                'ownTitle' => 'The sea',
                'note' => 'Wind',
                'sport' => 'cycling',
                'distanceMeters' => 60500.5,
                'durationSeconds' => 7200,
                'elevationGainMeters' => 400,
                'elevationLossMeters' => 300,
                'photoCount' => 250,
                'arePhotosChosen' => true,
                'mainPhotoId' => 'p1',
                'activities' => [[
                    'id' => 'a1',
                    'sport' => 'cycling',
                    'name' => 'Coast road',
                    'startedAt' => '2026-05-01T09:00:00.000Z',
                    'endedAt' => '2026-05-01T12:30:00.000Z',
                    'durationSeconds' => 7200,
                    'distanceMeters' => 60500.5,
                    'elevationGainMeters' => 400,
                    'elevationLossMeters' => 300,
                    'route' => ['_p~iF~ps|U_ulLnnqC'],
                    'heights' => [100, 200],
                ]],
                'leftOut' => [
                    ['id' => 'a2', 'sport' => 'cycling', 'name' => 'Coast road', 'distanceMeters' => 60500.5],
                ],
                'weather' => [
                    'temperatureCelsius' => 14,
                    'lowestCelsius' => 10.5,
                    'highestCelsius' => 16.5,
                    'feelsLikeCelsius' => 12,
                    'sky' => 'HEAVY_RAIN',
                    'daylight' => true,
                    'wind' => ['metersPerSecond' => 4, 'gustsMetersPerSecond' => 9.5, 'directionDegrees' => 270],
                ],
                'towns' => [['name' => 'Northtown', 'country' => 'XW', 'isFirst' => true]],
                'summits' => [[
                    'name' => 'Blue Hill',
                    'isPass' => false,
                    'elevationMeters' => 400,
                    'latitude' => 10.5,
                    'longitude' => 20.5,
                    'isFirst' => false,
                ]],
                'photos' => [[
                    'id' => 'p1',
                    'takenAt' => '2026-05-01T10:00:00.000Z',
                    'isVideo' => true,
                    'caption' => 'Low tide',
                    'position' => ['latitude' => 10, 'longitude' => 20],
                    'alongMeters' => 15125,
                    'width' => 400,
                    'height' => 300,
                    'thumbnailPath' => '/thumbnails/t1.webp',
                    'large' => ['id' => 'f1'],
                    'clip' => ['id' => 'c1'],
                ]],
            ], [
                'number' => 2,
                'day' => '2026-05-02',
                'startsAt' => '2026-05-01T23:00:00.000Z',
                'endsAt' => '2026-05-02T23:00:00.000Z',
                'title' => null,
                'ownTitle' => null,
                'note' => null,
                'sport' => null,
                'distanceMeters' => 0,
                'durationSeconds' => 0,
                'elevationGainMeters' => 0,
                'elevationLossMeters' => null,
                'photoCount' => 0,
                'arePhotosChosen' => false,
                'mainPhotoId' => null,
                'activities' => [],
                'leftOut' => [],
                'weather' => null,
                'towns' => [],
                'summits' => [],
                'photos' => [],
            ]],
        ]]], $answer);
    }

    public function testThePicturesThemselvesAreOnlyReadWhenAskedFor(): void
    {
        $photos = new InMemoryPhotos();
        $useCases = [ShowTrip::class => StandIn::giving(self::shown())];
        $photos->isReachable = false;
        self::assertArrayNotHasKey('errors', self::ask(self::PAGE, $useCases, photos: $photos));
        $query = '{ trip(id: "x") { cover { thumbnail } days { photos { thumbnail } } } }';
        self::assertArrayHasKey('errors', self::ask($query, $useCases, photos: $photos));

        $photos->isReachable = true;
        $photos->photos['p1'] = self::photo()->photo->withThumbnail('UklGRg==');

        self::assertSame(['data' => ['trip' => [
            'cover' => ['thumbnail' => 'UklGRg=='],
            'days' => [['photos' => [['thumbnail' => 'UklGRg==']]], ['photos' => []]],
        ]]], self::ask($query, $useCases, photos: $photos));
    }

    public function testNoSuchTrip(): void
    {
        self::assertSame(
            ['data' => ['trip' => null]],
            self::ask('{ trip(id: "x") { name } }', [ShowTrip::class => StandIn::giving(new NoSuchTrip())]),
        );
    }

    /** @return iterable<string, array{string, string, array<string, mixed>, class-string, object}> */
    public static function changes(): iterable
    {
        yield 'a new one' => [
            'createTrip',
            'CreateTripInput',
            ['name' => 'Silver Coast', 'from' => '2026-05-01', 'to' => '2026-05-02', 'timeZone' => 'Europe/London'],
            CreateTrip::class,
            new TripToCreate('Silver Coast', '2026-05-01', '2026-05-02', 'Europe/London'),
        ];
        yield 'all of it' => [
            'changeTrip',
            'ChangeTripInput',
            [
                'id' => 'x',
                'name' => 'Silver Coast',
                'from' => '2026-05-01',
                'to' => '2026-05-02',
                'timeZone' => 'Europe/London',
                'text' => '',
                'coverPhotoId' => 'p1',
            ],
            ChangeTrip::class,
            new TripChange('x', 'Silver Coast', '2026-05-01', '2026-05-02', 'Europe/London', '', 'p1'),
        ];
        yield 'one thing of it' => [
            'changeTrip',
            'ChangeTripInput',
            ['id' => 'x', 'text' => 'Sun'],
            ChangeTrip::class,
            new TripChange('x', text: 'Sun'),
        ];
        yield 'a day' => [
            'changeTripDay',
            'ChangeTripDayInput',
            ['tripId' => 'x', 'day' => '2026-05-01', 'title' => '', 'note' => 'Wind'],
            ChangeDay::class,
            new DayChange('x', '2026-05-01', '', 'Wind'),
        ];
        yield 'photos' => [
            'chooseTripPhotos',
            'ChooseTripPhotosInput',
            ['tripId' => 'x', 'day' => '2026-05-01', 'photoIds' => ['p1', 'p2']],
            ChoosePhotos::class,
            new PhotosToShow('x', '2026-05-01', ['p1', 'p2']),
        ];
        yield 'a main photo' => [
            'chooseMainPhoto',
            'ChooseMainPhotoInput',
            ['tripId' => 'x', 'day' => '2026-05-01', 'photoId' => 'p1'],
            ChooseMainPhoto::class,
            new MainPhoto('x', '2026-05-01', 'p1'),
        ];
        yield 'no main photo' => [
            'chooseMainPhoto',
            'ChooseMainPhotoInput',
            ['tripId' => 'x', 'day' => '2026-05-01', 'photoId' => null],
            ChooseMainPhoto::class,
            new MainPhoto('x', '2026-05-01', null),
        ];
        yield 'a caption' => [
            'captionTripPhoto',
            'CaptionTripPhotoInput',
            ['tripId' => 'x', 'photoId' => 'p1', 'caption' => 'Low tide'],
            CaptionPhoto::class,
            new CaptionToWrite('x', 'p1', 'Low tide'),
        ];
        yield 'left out' => [
            'leaveOutTripActivity',
            'LeaveOutTripActivityInput',
            ['tripId' => 'x', 'activityId' => 'a1'],
            LeaveOutActivity::class,
            new ActivityToLeaveOut('x', 'a1', true),
        ];
        yield 'put back' => [
            'leaveOutTripActivity',
            'LeaveOutTripActivityInput',
            ['tripId' => 'x', 'activityId' => 'a1', 'leftOut' => false],
            LeaveOutActivity::class,
            new ActivityToLeaveOut('x', 'a1', false),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param class-string $useCase
     */
    #[DataProvider('changes')]
    public function testAChange(string $field, string $type, array $input, string $useCase, object $command): void
    {
        $change = StandIn::giving(self::trip());
        $show = StandIn::giving(self::shown());

        $answer = self::ask(self::mutation($field, $type), [$useCase => $change, ShowTrip::class => $show], $input);

        self::assertEquals($command, $change->received());
        self::assertEquals(new TripQuery(self::ID), $show->received());
        self::assertSame(['data' => [$field => ['trip' => ['id' => self::ID], 'userErrors' => []]]], $answer);
    }

    /** @return iterable<string, array{DomainError, list<string>, string}> */
    public static function refusals(): iterable
    {
        yield 'no such trip' => [new NoSuchTrip(), ['input', 'tripId'], 'NOT_FOUND'];
        yield 'a day' => [new InvalidValue('day', 'NOT_IN_TRIP', 'No.'), ['input', 'day'], 'NOT_IN_TRIP'];
    }

    /** @param list<string> $path */
    #[DataProvider('refusals')]
    public function testAChangeRefused(DomainError $error, array $path, string $code): void
    {
        self::assertSame(
            ['data' => ['changeTripDay' => ['trip' => null, 'userErrors' => [['path' => $path, 'code' => $code]]]]],
            self::ask(
                self::mutation('changeTripDay', 'ChangeTripDayInput'),
                [ChangeDay::class => StandIn::giving($error)],
                ['tripId' => 'x', 'day' => '2026-05-09'],
            ),
        );
    }

    public function testShared(): void
    {
        $share = StandIn::giving(self::shown(new Share(
            self::trip()->id,
            ShareAddress::fromTrusted('AAAAAAAAAAAAAAAAAAAAAA'),
            true,
            false,
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
        )));
        $asked = '{ trip { share { url withPhotos withNotes sharedAt } } userErrors { path code } }';
        $query = 'mutation ($input: ShareTripInput!) { shareTrip(input: $input) ' . $asked . ' }';

        self::assertSame(['data' => ['shareTrip' => ['trip' => ['share' => [
            'url' => 'https://share.localhost/trip/AAAAAAAAAAAAAAAAAAAAAA',
            'withPhotos' => true,
            'withNotes' => false,
            'sharedAt' => '2026-12-10T12:00:00.000Z',
        ]], 'userErrors' => []]]], self::ask(
            $query,
            [ShareTrip::class => $share],
            ['tripId' => 'x', 'withNotes' => false],
        ));
        self::assertEquals(new TripToShare('x', true, false), $share->received());
        self::assertSame(
            ['data' => ['shareTrip' => [
                'trip' => null,
                'userErrors' => [['path' => ['input', 'tripId'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [ShareTrip::class => StandIn::giving(new NoSuchTrip())], ['tripId' => 'x']),
        );
    }

    public function testNoLongerShared(): void
    {
        $query = 'mutation { stopSharingTrip(tripId: "x")'
            . ' { trip { share { url } } userErrors { path code } } }';
        $stop = StandIn::giving(self::trip());

        self::assertSame(
            ['data' => ['stopSharingTrip' => ['trip' => ['share' => null], 'userErrors' => []]]],
            self::ask($query, [StopSharing::class => $stop, ShowTrip::class => StandIn::giving(self::shown())]),
        );
        self::assertEquals(new TripToHide('x'), $stop->received());
        self::assertSame(
            ['data' => ['stopSharingTrip' => [
                'trip' => null,
                'userErrors' => [['path' => ['tripId'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [StopSharing::class => StandIn::giving(new NoSuchTrip())]),
        );
    }

    public function testRemoved(): void
    {
        $query = 'mutation { removeTrip(id: "x") { removedId userErrors { path code } } }';
        $remove = StandIn::giving(new RemovedTrip(Uuid::fromTrusted(self::ID)));

        self::assertSame(
            ['data' => ['removeTrip' => ['removedId' => self::ID, 'userErrors' => []]]],
            self::ask($query, [RemoveTrip::class => $remove]),
        );
        self::assertEquals(new TripToRemove('x'), $remove->received());
        self::assertSame(
            ['data' => ['removeTrip' => [
                'removedId' => null,
                'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [RemoveTrip::class => StandIn::giving(new NoSuchTrip())]),
        );
    }

    public function testAServiceThatIsDownIsAGraphQLError(): void
    {
        $down = StandIn::giving(new BrokenPipe(new RuntimeException('Down'), 'step'));

        self::assertArrayHasKey('errors', self::ask('{ trips { id } }', [ShowTrips::class => $down]));
        self::assertArrayHasKey('errors', self::ask('{ trip(id: "x") { id } }', [ShowTrip::class => $down]));
        self::assertArrayHasKey('errors', self::ask('mutation { removeTrip(id: "x") { removedId } }', [
            RemoveTrip::class => $down,
        ]));
        self::assertArrayHasKey('errors', self::ask(self::mutation('changeTripDay', 'ChangeTripDayInput'), [
            ChangeDay::class => $down,
        ], ['tripId' => 'x', 'day' => '2026-05-01']));
    }

    private static function mutation(string $field, string $type): string
    {
        return "mutation(\$input: $type!) { $field(input: \$input) { trip { id } userErrors { path code } } }";
    }

    private static function trip(): Trip
    {
        return new Trip(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('Two days of sun'),
            new DateTimeImmutable('2026-05-10T12:00:00Z'),
        );
    }

    private static function shown(?Share $share = null): ShownTrip
    {
        $trip = self::trip();
        [$first, $second] = [Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')];

        return new ShownTrip($trip, [
            new ShownDay(
                $first,
                $first->in($trip->zone),
                Words::fromTrusted('The sea'),
                Words::fromTrusted('Wind'),
                [new ShownActivity(self::activity('a1'), [100, 200])],
                [self::activity('a2')],
                [self::photo()],
                250,
                true,
                HubId::fromTrusted('p1'),
            ),
            new ShownDay($second, $second->in($trip->zone), Words::none(), Words::none(), [], [], [], 0, false, null),
        ], self::photo(), $share);
    }

    private static function activity(string $id): Activity
    {
        return new Activity(
            HubId::fromTrusted($id),
            'cycling',
            'Coast road',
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

    private static function photo(): ShownPhoto
    {
        $takenAt = new DateTimeImmutable('2026-05-01T10:00:00Z');

        return new ShownPhoto(
            new Photo(
                HubId::fromTrusted('p1'),
                $takenAt,
                true,
                null,
                400,
                300,
                'f1',
                clipFile: 'c1',
                thumbnailPath: '/thumbnails/t1.webp',
            ),
            Words::fromTrusted('Low tide'),
            Position::fromTrusted(10.0, 20.0),
            onWay: new OnWay(HubId::fromTrusted('a1'), 0.25),
        );
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $input
     * @return array<array-key, mixed>
     */
    private static function ask(
        string $query,
        array $useCases,
        array $input = [],
        ?InMemoryPhotos $photos = null,
    ): array {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
            ...($photos === null ? [] : [Photos::class => $photos]),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint(Requests::json('/graphql/admin', [
            'query' => $query,
            'variables' => $input === [] ? [] : ['input' => $input],
        ]));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }
        $json = Responses::json($answer);
        self::assertIsArray($json);

        return $json;
    }
}
