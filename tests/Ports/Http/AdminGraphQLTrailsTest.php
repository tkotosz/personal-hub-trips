<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AnswerActivity\AnswerActivity;
use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Application\ChangeTrail\ChangeTrail;
use App\Application\ChangeTrail\Data\TrailChange;
use App\Application\ChooseOutingMainPhoto\ChooseOutingMainPhoto;
use App\Application\ChooseOutingMainPhoto\Data\OutingMainPhoto;
use App\Application\ChooseOutingPhotos\ChooseOutingPhotos;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Application\CreateTrail\CreateTrail;
use App\Application\CreateTrail\Data\TrailToCreate;
use App\Application\DrawTrail\Data\TrailToDraw;
use App\Application\DrawTrail\DrawTrail;
use App\Application\NoteOuting\Data\OutingNote;
use App\Application\NoteOuting\NoteOuting;
use App\Application\RemoveTrail\Data\RemovedTrail;
use App\Application\RemoveTrail\Data\TrailToRemove;
use App\Application\RemoveTrail\RemoveTrail;
use App\Application\ShowAdventures\ReadModel\ListedAdventure;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use App\Application\ShowAdventures\ReadModel\ListedTrail;
use App\Application\ShowAdventures\ShowAdventures;
use App\Application\ShowTrail\Data\OnTrail;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Application\ShowTrail\ShowTrail;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrail;
use App\Domain\Passage;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Position;
use App\Domain\SummitReached;
use App\Domain\TimeZone;
use App\Domain\TownReached;
use App\Domain\Trail;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use App\Domain\TrailStage;
use App\Domain\TrailStamp;
use App\Domain\Uuid;
use App\Domain\Words;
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

/** What the GraphQL endpoint says about trails and adventures, stand-ins in place of the use cases. */
final class AdminGraphQLTrailsTest extends TestCase
{
    private const string ID = '0198c2a0-0000-4000-8000-000000000001';
    private const string PAGE = '{ trail(id: "x") { id name kind state timeZone text distanceMeters officialMeters'
        . ' doneMeters cover { id thumbnailPath large { id } }'
        . ' stages { number name distanceMeters climbMeters isDone doneParts { from to } route heights }'
        . ' stamps { name latitude longitude stage alongMeters stampedOn }'
        . ' outings { activity { id name startedAt route heights } day note stages onTrailMeters towns { name }'
        . ' summits { name } photos { photo { id caption position { latitude longitude } } stage alongMeters }'
        . ' photoCount arePhotosChosen mainPhotoId tripId } planned { tripId name from to stages }'
        . ' asked { id sport name day startedAt distanceMeters route share onTrailMeters stages isLikely }'
        . ' declined { id sport name startedAt distanceMeters } } }';

    public function testTheAdventures(): void
    {
        $trip = new ListedAdventure(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Coast'),
            null,
            Day::fromTrusted('2026-05-01'),
            Day::fromTrusted('2026-05-02'),
            AdventureState::Finished,
            self::photo(),
            true,
            true,
            true,
        );
        $trail = new ListedAdventure(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Way'),
            new ListedTrail(TrailKind::OnFoot, 500.0, TrailProgress::of(self::line(), [self::passage()])),
            null,
            null,
            AdventureState::Planned,
            null,
            false,
            false,
            false,
        );

        self::assertSame(['data' => ['adventures' => [
            [
                'id' => self::ID,
                'name' => 'Silver Coast',
                'trail' => null,
                'from' => '2026-05-01',
                'to' => '2026-05-02',
                'state' => 'FINISHED',
                'cover' => ['id' => 'p1', 'thumbnailPath' => '/thumbnails/t1.webp', 'large' => ['id' => 'f1']],
                'isShared' => true,
                'isOnSite' => true,
                'isPlanned' => true,
            ],
            [
                'id' => self::ID,
                'name' => 'Silver Way',
                'trail' => [
                    'kind' => 'ON_FOOT',
                    'distanceMeters' => 500,
                    'doneMeters' => 300,
                    'stageCount' => 2,
                    'doneStageCount' => 1,
                ],
                'from' => null,
                'to' => null,
                'state' => 'PLANNED',
                'cover' => null,
                'isShared' => false,
                'isOnSite' => false,
                'isPlanned' => false,
            ],
        ]]], self::ask(
            '{ adventures { id name trail { kind distanceMeters doneMeters stageCount doneStageCount } from to state'
            . ' cover { id thumbnailPath large { id } } isShared isOnSite isPlanned } }',
            [ShowAdventures::class => StandIn::giving(new ListedAdventures([$trip, $trail]))],
        ));
    }

    public function testThePageOfATrail(): void
    {
        $show = StandIn::giving(self::shown());

        $answer = self::ask(self::PAGE, [ShowTrail::class => $show]);

        self::assertEquals(new TrailQuery('x'), $show->received());
        self::assertSame(['data' => ['trail' => [
            'id' => self::ID,
            'name' => 'Silver Way',
            'kind' => 'ON_FOOT',
            'state' => 'ONGOING',
            'timeZone' => 'Europe/London',
            'text' => 'From gate to lake',
            'distanceMeters' => 500,
            'officialMeters' => 520,
            'doneMeters' => 300,
            'cover' => ['id' => 'p1', 'thumbnailPath' => '/thumbnails/t1.webp', 'large' => ['id' => 'f1']],
            'stages' => [
                [
                    'number' => 6,
                    'name' => 'Gate, Mill',
                    'distanceMeters' => 200,
                    'climbMeters' => 20,
                    'isDone' => true,
                    'doneParts' => [['from' => 0, 'to' => 1]],
                    'route' => '_c`|@_gayB_pR?',
                    'heights' => [100, 120],
                ],
                [
                    'number' => 7,
                    'name' => 'Mill, Lake',
                    'distanceMeters' => 300,
                    'climbMeters' => 0,
                    'isDone' => false,
                    'doneParts' => [['from' => 1, 'to' => 1]],
                    'route' => '_ts|@_gayB_pR?_pR?',
                    'heights' => [120, 90, 80],
                ],
            ],
            'stamps' => [
                [
                    'name' => 'Gate',
                    'latitude' => 10,
                    'longitude' => 20,
                    'stage' => 6,
                    'alongMeters' => 0,
                    'stampedOn' => '2026-05-01',
                ],
                [
                    'name' => 'Lake',
                    'latitude' => 10.5,
                    'longitude' => 20,
                    'stage' => 7,
                    'alongMeters' => 500,
                    'stampedOn' => null,
                ],
            ],
            'outings' => [[
                'activity' => [
                    'id' => 'a1',
                    'name' => 'Walk',
                    'startedAt' => '2026-05-01T09:00:00.000Z',
                    'route' => ['_p~iF~ps|U_ulLnnqC'],
                    'heights' => [],
                ],
                'day' => '2026-05-01',
                'note' => 'Fog',
                'stages' => [6],
                'onTrailMeters' => 1200,
                'towns' => [['name' => 'Milltown']],
                'summits' => [['name' => 'Blue Hill']],
                'photos' => [
                    [
                        'photo' => [
                            'id' => 'p1',
                            'caption' => null,
                            'position' => ['latitude' => 10.5, 'longitude' => 20],
                        ],
                        'stage' => 7,
                        'alongMeters' => 350,
                    ],
                    [
                        'photo' => ['id' => 'p1', 'caption' => null, 'position' => null],
                        'stage' => null,
                        'alongMeters' => null,
                    ],
                ],
                'photoCount' => 9,
                'arePhotosChosen' => true,
                'mainPhotoId' => 'p1',
                'tripId' => '0198c2a0-0000-4000-8000-000000000009',
            ]],
            'planned' => [[
                'tripId' => '0198c2a0-0000-4000-8000-000000000008',
                'name' => 'Autumn walk',
                'from' => '2026-09-10',
                'to' => '2026-09-11',
                'stages' => [6, 7],
            ]],
            'asked' => [[
                'id' => 'a2',
                'sport' => 'hiking',
                'name' => 'Walk',
                'day' => '2026-05-01',
                'startedAt' => '2026-05-01T09:00:00.000Z',
                'distanceMeters' => 4000.5,
                'route' => ['_p~iF~ps|U_ulLnnqC'],
                'share' => 0.75,
                'onTrailMeters' => 1200,
                'stages' => [6],
                'isLikely' => true,
            ]],
            'declined' => [[
                'id' => 'a3',
                'sport' => 'hiking',
                'name' => 'Walk',
                'startedAt' => '2026-05-01T09:00:00.000Z',
                'distanceMeters' => 4000.5,
            ]],
        ]]], $answer);
    }

    public function testNoSuchTrail(): void
    {
        self::assertSame(
            ['data' => ['trail' => null]],
            self::ask('{ trail(id: "x") { name } }', [ShowTrail::class => StandIn::giving(new NoSuchTrail())]),
        );
    }

    /** @return iterable<string, array{string, string, array<string, mixed>, class-string, object}> */
    public static function changes(): iterable
    {
        yield 'a new one' => [
            'createTrail',
            'CreateTrailInput',
            ['name' => 'Silver Way', 'kind' => 'BY_BIKE', 'timeZone' => 'Europe/London', 'fileId' => 'f1'],
            CreateTrail::class,
            new TrailToCreate('Silver Way', TrailKind::ByBike, 'Europe/London', 'f1'),
        ];
        yield 'all of it' => [
            'changeTrail',
            'ChangeTrailInput',
            ['id' => 'x', 'name' => 'Silver Way', 'text' => '', 'officialMeters' => 520, 'coverPhotoId' => 'p1'],
            ChangeTrail::class,
            new TrailChange('x', 'Silver Way', '', 520, 'p1'),
        ];
        yield 'one thing of it' => [
            'changeTrail',
            'ChangeTrailInput',
            ['id' => 'x', 'text' => 'Fog'],
            ChangeTrail::class,
            new TrailChange('x', text: 'Fog'),
        ];
        yield 'another line' => [
            'drawTrail',
            'DrawTrailInput',
            ['trailId' => 'x', 'fileId' => 'f2'],
            DrawTrail::class,
            new TrailToDraw('x', 'f2'),
        ];
        yield 'yes' => [
            'answerTrailActivity',
            'AnswerTrailActivityInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'isPart' => true],
            AnswerActivity::class,
            new AnswerToKeep('x', 'a1', true),
        ];
        yield 'no' => [
            'answerTrailActivity',
            'AnswerTrailActivityInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'isPart' => false],
            AnswerActivity::class,
            new AnswerToKeep('x', 'a1', false),
        ];
        yield 'a note' => [
            'noteTrailOuting',
            'NoteTrailOutingInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'note' => 'Fog'],
            NoteOuting::class,
            new OutingNote('x', 'a1', 'Fog'),
        ];
        yield 'photos' => [
            'chooseTrailPhotos',
            'ChooseTrailPhotosInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'photoIds' => ['p1', 'p2']],
            ChooseOutingPhotos::class,
            new OutingPhotos('x', 'a1', ['p1', 'p2']),
        ];
        yield 'a main photo' => [
            'chooseOutingMainPhoto',
            'ChooseOutingMainPhotoInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'photoId' => 'p1'],
            ChooseOutingMainPhoto::class,
            new OutingMainPhoto('x', 'a1', 'p1'),
        ];
        yield 'no main photo' => [
            'chooseOutingMainPhoto',
            'ChooseOutingMainPhotoInput',
            ['trailId' => 'x', 'activityId' => 'a1', 'photoId' => null],
            ChooseOutingMainPhoto::class,
            new OutingMainPhoto('x', 'a1', null),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param class-string $useCase
     */
    #[DataProvider('changes')]
    public function testAChange(string $field, string $type, array $input, string $useCase, object $command): void
    {
        $change = StandIn::giving(self::trail());
        $show = StandIn::giving(self::shown());

        $answer = self::ask(self::mutation($field, $type), [$useCase => $change, ShowTrail::class => $show], $input);

        self::assertEquals($command, $change->received());
        self::assertEquals(new TrailQuery(self::ID), $show->received());
        self::assertSame(['data' => [$field => ['trail' => ['id' => self::ID], 'userErrors' => []]]], $answer);
    }

    /** @return iterable<string, array{DomainError, list<string>, string}> */
    public static function refusals(): iterable
    {
        yield 'no such trail' => [new NoSuchTrail(), ['input', 'trailId'], 'NOT_FOUND'];
        yield 'a file' => [new InvalidValue('fileId', 'NO_GPX', 'No.'), ['input', 'fileId'], 'NO_GPX'];
    }

    /** @param list<string> $path */
    #[DataProvider('refusals')]
    public function testAChangeRefused(DomainError $error, array $path, string $code): void
    {
        self::assertSame(
            ['data' => ['drawTrail' => ['trail' => null, 'userErrors' => [['path' => $path, 'code' => $code]]]]],
            self::ask(
                self::mutation('drawTrail', 'DrawTrailInput'),
                [DrawTrail::class => StandIn::giving($error)],
                ['trailId' => 'x', 'fileId' => 'f1'],
            ),
        );
    }

    public function testRemoved(): void
    {
        $query = 'mutation { removeTrail(id: "x") { removedId userErrors { path code } } }';
        $remove = StandIn::giving(new RemovedTrail(Uuid::fromTrusted(self::ID)));

        self::assertSame(
            ['data' => ['removeTrail' => ['removedId' => self::ID, 'userErrors' => []]]],
            self::ask($query, [RemoveTrail::class => $remove]),
        );
        self::assertEquals(new TrailToRemove('x'), $remove->received());
        self::assertSame(
            ['data' => ['removeTrail' => [
                'removedId' => null,
                'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [RemoveTrail::class => StandIn::giving(new NoSuchTrail())]),
        );
    }

    public function testAServiceThatIsDownIsAGraphQLError(): void
    {
        $down = StandIn::giving(new BrokenPipe(new RuntimeException('Down'), 'step'));

        self::assertArrayHasKey('errors', self::ask('{ adventures { id } }', [ShowAdventures::class => $down]));
        self::assertArrayHasKey('errors', self::ask('{ trail(id: "x") { id } }', [ShowTrail::class => $down]));
        self::assertArrayHasKey('errors', self::ask('mutation { removeTrail(id: "x") { removedId } }', [
            RemoveTrail::class => $down,
        ]));
        self::assertArrayHasKey('errors', self::ask(self::mutation('drawTrail', 'DrawTrailInput'), [
            DrawTrail::class => $down,
        ], ['trailId' => 'x', 'fileId' => 'f1']));
    }

    private static function mutation(string $field, string $type): string
    {
        return "mutation(\$input: $type!) { $field(input: \$input) { trail { id } userErrors { path code } } }";
    }

    private static function trail(): Trail
    {
        return new Trail(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Way'),
            TrailKind::OnFoot,
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('From gate to lake'),
            520,
            new DateTimeImmutable('2026-05-10T12:00:00Z'),
        );
    }

    /** Two stages of two and three points, 100 meters for each point. */
    private static function line(): TrailLine
    {
        return TrailLine::fromStore([
            new TrailStage(6, Name::fromTrusted('Gate, Mill'), 200.0, [[10.0, 20.0, 100], [10.1, 20.0, 120]]),
            new TrailStage(7, Name::fromTrusted('Mill, Lake'), 300.0, [
                [10.1, 20.0, 120],
                [10.2, 20.0, 90],
                [10.3, 20.0, 80],
            ]),
        ], [
            new TrailStamp(Name::fromTrusted('Gate'), Position::fromTrusted(10.0, 20.0), 0),
            new TrailStamp(Name::fromTrusted('Lake'), Position::fromTrusted(10.5, 20.0), 4),
        ]);
    }

    private static function passage(): Passage
    {
        return new Passage(0.75, [0, 1, 3], 1200.0, [0]);
    }

    private static function shown(): ShownTrail
    {
        $place = Position::fromTrusted(10.5, 20.0);

        return new ShownTrail(
            self::trail(),
            self::line(),
            TrailProgress::of(self::line(), [self::passage()]),
            [new ShownOuting(
                self::activity('a1'),
                Day::fromTrusted('2026-05-01'),
                self::passage(),
                [6],
                Words::fromTrusted('Fog'),
                [new TrailPhoto(self::photo(), $place, 3), new TrailPhoto(self::photo(), null, null)],
                9,
                true,
                HubId::fromTrusted('p1'),
                Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000009'),
            )],
            [new OnTrail(self::activity('a2'), self::passage())],
            [self::activity('a3')],
            self::photo(),
            planned: [new PlannedTrip(
                Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000008'),
                Name::fromTrusted('Autumn walk'),
                Period::fromTrusted(Day::fromTrusted('2026-09-10'), Day::fromTrusted('2026-09-11')),
                TimeZone::fromTrusted('Europe/London'),
                PlanHead::fromStore(['stages' => [6, 7]]),
                [],
            )],
        );
    }

    private static function activity(string $id): Activity
    {
        return new Activity(
            HubId::fromTrusted($id),
            'hiking',
            'Walk',
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            7200,
            4000.5,
            400.0,
            ['_p~iF~ps|U_ulLnnqC'],
            null,
            [new TownReached('t1', 'Milltown', 'XW', true)],
            [new SummitReached('s1', 'Blue Hill', false, 400, Position::fromTrusted(10.5, 20.5), false)],
        );
    }

    private static function photo(): Photo
    {
        $takenAt = new DateTimeImmutable('2026-05-01T10:00:00Z');

        return new Photo(
            HubId::fromTrusted('p1'),
            $takenAt,
            false,
            null,
            400,
            300,
            'f1',
            thumbnailPath: '/thumbnails/t1.webp',
        );
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $input
     * @return array<array-key, mixed>
     */
    private static function ask(string $query, array $useCases, array $input = []): array
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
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
