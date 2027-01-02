<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AllowDaysOff\AllowDaysOff;
use App\Application\AllowDaysOff\Data\DaysToAllow;
use App\Application\ChangePlan\ChangePlan;
use App\Application\ChangePlan\Data\PlanChange;
use App\Application\ChangePlanPlaces\ChangePlanPlaces;
use App\Application\ChangePlanPlaces\Data\PlacesToChange;
use App\Application\ChoosePlanVersion\ChoosePlanVersion;
use App\Application\ChoosePlanVersion\Data\VersionToChoose;
use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\DrawPlanDay\Data\DayToDraw;
use App\Application\DrawPlanDay\DrawPlanDay;
use App\Application\MakeGarminFile\Data\GarminFile;
use App\Application\MakeGarminFile\Data\WayFile;
use App\Application\MakeGarminFile\MakeGarminFile;
use App\Application\SavePlanDay\Data\DayToSave;
use App\Application\SavePlanDay\SavePlanDay;
use App\Application\ShowPlan\Data\PlanQuery;
use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\ShowPlan\ShowPlan;
use App\Application\ShowPlanPictures\ReadModel\PlanPictures;
use App\Application\ShowPlanPictures\ShowPlanPictures;
use App\Application\ShowYear\Data\YearQuery;
use App\Application\ShowYear\ReadModel\ShownYear;
use App\Application\ShowYear\ShowYear;
use App\Application\TickTodo\Data\TodoToTick;
use App\Application\TickTodo\TickTodo;
use App\Application\YearTrip;
use App\Domain\AdventureState;
use App\Domain\Day;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\TripPlan;
use App\Domain\Plan\WayOfDay;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Tests\Support\InventedPlan;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** What is planned, asked and changed over GraphQL, stand-ins in place of the use cases: the translation both ways. */
final class AdminGraphQLPlansTest extends TestCase
{
    private const string ID = '0198c2a0-0000-4000-8000-000000000001';
    private const string TRAIL = '0198c2a0-0000-4000-8000-000000000002';

    public function testAYear(): void
    {
        $show = StandIn::giving(new ShownYear(2026, 25, [
            self::shown(InventedPlan::plan())->trip,
            self::shown(TripPlan::none())->trip,
        ]));

        self::assertSame(['data' => ['tripYear' => [
            'year' => 2026,
            'daysOffAllowance' => 25,
            'trips' => [
                [
                    'id' => self::ID,
                    'name' => 'Silver Coast',
                    'from' => '2026-05-01',
                    'to' => '2026-05-02',
                    'state' => 'PLANNED',
                    'rideDayCount' => 1,
                    'distanceMeters' => 1501,
                    'climbMeters' => 20,
                    'outline' => ['_c`|@_gayBo}@?'],
                    'plan' => [
                        'color' => '#45c4e6',
                        'daysOff' => [1],
                        'ideas' => [['id' => 'idea-1']],
                        'files' => [['name' => 'Ticket', 'file' => ['id' => 'ticket-1']]],
                    ],
                ],
                [
                    'id' => self::ID,
                    'name' => 'Silver Coast',
                    'from' => '2026-05-01',
                    'to' => '2026-05-02',
                    'state' => 'PLANNED',
                    'rideDayCount' => 0,
                    'distanceMeters' => 0,
                    'climbMeters' => 0,
                    'outline' => [],
                    'plan' => null,
                ],
            ],
        ]]], self::ask(
            '{ tripYear(year: 2026) { year daysOffAllowance trips { id name from to state rideDayCount distanceMeters'
            . ' climbMeters outline plan { color daysOff ideas { id } files { name file { id } } } } } }',
            [ShowYear::class => $show],
        ));
        self::assertEquals(new YearQuery(2026), $show->received());
    }

    public function testAPlan(): void
    {
        $show = StandIn::giving(self::shown(InventedPlan::plan(), 'Silver Way'));
        $pictures = StandIn::giving(new PlanPictures(['a-mill' => 'UklGRg==']));

        $answer = self::ask(
            '{ tripPlan(id: "x") { timeZone trip { name } head { summary trail { name } } days { number day version'
            . ' kind title route { distanceMeters file { id } } sights { name picture } } } }',
            [ShowPlan::class => $show, ShowPlanPictures::class => $pictures],
        );

        self::assertEquals(new PlanQuery('x'), $show->received());
        self::assertSame(['data' => ['tripPlan' => [
            'timeZone' => 'Europe/London',
            'trip' => ['name' => 'Silver Coast'],
            'head' => ['summary' => 'From the gate to the mill', 'trail' => ['name' => 'Silver Way']],
            'days' => [
                [
                    'number' => 1,
                    'day' => '2026-05-01',
                    'version' => 3,
                    'kind' => 'RIDE',
                    'title' => 'To the mill',
                    'route' => ['distanceMeters' => 1500.5, 'file' => ['id' => 'mill.gpx']],
                    'sights' => [['name' => 'The mill', 'picture' => 'UklGRg==']],
                ],
                [
                    'number' => 2,
                    'day' => '2026-05-02',
                    'version' => 0,
                    'kind' => 'REST',
                    'title' => null,
                    'route' => null,
                    'sights' => [],
                ],
            ],
        ]]], $answer);
    }

    public function testPicturesAreReadOnlyWhenTheyAreAskedFor(): void
    {
        $broken = StandIn::giving(new BrokenPipe(new RuntimeException('out of reach'), 'a step'));

        $answer = self::ask('{ tripPlan(id: "x") { days { sights { name } } } }', [
            ShowPlan::class => StandIn::giving(self::shown(InventedPlan::plan())),
            ShowPlanPictures::class => $broken,
        ]);

        self::assertSame(['data' => ['tripPlan' => ['days' => [
            ['sights' => [['name' => 'The mill']]],
            ['sights' => []],
        ]]]], $answer);
    }

    public function testNoSuchTrip(): void
    {
        self::assertSame(['data' => ['tripPlan' => null]], self::ask(
            '{ tripPlan(id: "x") { timeZone } }',
            [ShowPlan::class => StandIn::giving(new NoSuchTrip())],
        ));
    }

    public function testOnlyWhatIsGivenOfAPlanChanges(): void
    {
        $change = StandIn::giving(self::trip());

        $answer = self::ask(
            'mutation { changeTripPlan(input: { tripId: "x", summary: null, daysOff: [2], todos: [{ what: "Book" }] })'
            . ' { plan { trip { id } } userErrors { code } } }',
            [ChangePlan::class => $change, ShowPlan::class => StandIn::giving(self::shown(InventedPlan::plan()))],
        );

        self::assertEquals(new PlanChange('x', [
            'summary' => null,
            'daysOff' => [2],
            'todos' => [['what' => 'Book', 'isHard' => false, 'isDone' => false]],
        ]), $change->received());
        self::assertSame(
            ['data' => ['changeTripPlan' => ['plan' => ['trip' => ['id' => self::ID]], 'userErrors' => []]]],
            $answer,
        );
    }

    /** @return iterable<string, array{class-string, object, string}> */
    public static function changes(): iterable
    {
        yield 'a day' => [
            SavePlanDay::class,
            new DayToSave('x', 1, 2, [
                'kind' => 'RIDE',
                'versions' => [],
                'chosen' => 0,
                'notes' => [],
                'warnings' => [],
                'drives' => [],
                'links' => [],
                'open' => [],
                'otherWays' => [],
                'sights' => [],
            ]),
            'saveTripPlanDay(input: { tripId: "x", number: 1, version: 2, day: { kind: RIDE } })',
        ];
        yield 'the way of a day' => [
            DrawPlanDay::class,
            new DayToDraw('x', 1, null, 'f1'),
            'drawTripPlanDay(input: { tripId: "x", number: 1, fileId: "f1" })',
        ];
        yield 'the way of a version' => [
            DrawPlanDay::class,
            new DayToDraw('x', 1, 2, 'f1'),
            'drawTripPlanDay(input: { tripId: "x", number: 1, version: 2, fileId: "f1" })',
        ];
        yield 'the places of a day' => [
            ChangePlanPlaces::class,
            new PlacesToChange('x', 1, 2, new WayOfDay(), [
                'add' => [],
                'change' => [['name' => 'Mill', 'note' => 'Shut']],
                'remove' => [['name' => 'Gate', 'alongMeters' => 5]],
            ]),
            'changeTripPlanPlaces(input: { tripId: "x", number: 1, version: 2,'
                . ' change: [{ name: "Mill", note: "Shut" }], remove: [{ name: "Gate", alongMeters: 5 }] })',
        ];
        yield 'the places of another way' => [
            ChangePlanPlaces::class,
            new PlacesToChange('x', 1, 2, new WayOfDay(null, 3), ['add' => [], 'change' => [], 'remove' => []]),
            'changeTripPlanPlaces(input: { tripId: "x", number: 1, version: 2, ofOtherWay: 3 })',
        ];
        yield 'another version' => [
            ChoosePlanVersion::class,
            new VersionToChoose('x', 1, 2),
            'choosePlanVersion(tripId: "x", number: 1, version: 2)',
        ];
        yield 'a to-do' => [
            TickTodo::class,
            new TodoToTick('x', 't1', true),
            'tickTripTodo(tripId: "x", todoId: "t1", isDone: true)',
        ];
    }

    /** @param class-string $useCase */
    #[DataProvider('changes')]
    public function testAChange(string $useCase, object $command, string $mutation): void
    {
        $change = StandIn::giving(self::trip());

        $answer = self::ask("mutation { a: $mutation { userErrors { code } } }", [$useCase => $change]);

        self::assertEquals($command, $change->received());
        self::assertSame(['data' => ['a' => ['userErrors' => []]]], $answer);
    }

    /** @param class-string $useCase */
    #[DataProvider('changes')]
    public function testARefusedChange(string $useCase, object $command, string $mutation): void
    {
        $at = str_contains($mutation, 'input:') ? ['input'] : [];
        $mutation = "mutation { a: $mutation { plan { timeZone } userErrors { path code message } } }";
        $mistakes = new PlanMistakes(
            new PlanMistake(['day', 'route', 'line'], 'INVALID', 'No.'),
            new PlanMistake(['version'], 'CHANGED', 'Too late.'),
        );

        self::assertSame(['data' => ['a' => ['plan' => null, 'userErrors' => [
            ['path' => [...$at, 'day', 'route', 'line'], 'code' => 'INVALID', 'message' => 'No.'],
            ['path' => [...$at, 'version'], 'code' => 'CHANGED', 'message' => 'Too late.'],
        ]]]], self::ask($mutation, [$useCase => StandIn::giving($mistakes)]));
        self::assertSame(['data' => ['a' => ['plan' => null, 'userErrors' => [
            ['path' => [...$at, 'tripId'], 'code' => 'NOT_FOUND', 'message' => 'There is no such trip.'],
        ]]]], self::ask($mutation, [$useCase => StandIn::giving(new NoSuchTrip())]));
    }

    public function testTheFileForGarmin(): void
    {
        $query = '{ tripPlanGarminFile(tripId: "x", fileId: "f1") }';
        $make = StandIn::giving(new GarminFile('<gpx/>'));

        self::assertSame(
            ['data' => ['tripPlanGarminFile' => '<gpx/>']],
            self::ask($query, [MakeGarminFile::class => $make]),
        );
        self::assertEquals(new WayFile('x', 'f1'), $make->received());
        self::assertSame(
            ['data' => ['tripPlanGarminFile' => null]],
            self::ask($query, [MakeGarminFile::class => StandIn::giving(new NoSuchTrip())]),
        );
    }

    public function testDaysOff(): void
    {
        $allow = StandIn::giving(new DaysToAllow(2026, 20));
        $mutation = 'mutation { setDaysOffAllowance(year: 2026, days: 20) { year { daysOffAllowance }'
            . ' userErrors { path code } } }';

        self::assertSame(
            ['data' => ['setDaysOffAllowance' => ['year' => ['daysOffAllowance' => 20], 'userErrors' => []]]],
            self::ask($mutation, [
                AllowDaysOff::class => $allow,
                ShowYear::class => StandIn::giving(new ShownYear(2026, 20, [])),
            ]),
        );
        self::assertEquals(new DaysToAllow(2026, 20), $allow->received());
        self::assertSame(
            ['data' => ['setDaysOffAllowance' => [
                'year' => null,
                'userErrors' => [['path' => ['days'], 'code' => 'INVALID']],
            ]]],
            self::ask($mutation, [
                AllowDaysOff::class => StandIn::giving(PlanMistakes::one(['days'], 'INVALID', 'No.')),
            ]),
        );
    }

    public function testATripFromIdeas(): void
    {
        $create = StandIn::giving(PlanMistakes::one(['ideaIds', '1'], 'INVALID', 'No.'));

        $answer = self::ask(
            'mutation { createTrip(input: { name: "Silver Coast", from: "2026-05-01", to: "2026-05-02",'
            . ' timeZone: "Europe/London", ideaIds: ["i1", "i 2"], areDatesSettled: false })'
            . ' { trip { id } userErrors { path code } } }',
            [CreateTrip::class => $create],
        );

        self::assertEquals(
            new TripToCreate('Silver Coast', '2026-05-01', '2026-05-02', 'Europe/London', ['i1', 'i 2'], false),
            $create->received(),
        );
        self::assertSame(['data' => ['createTrip' => [
            'trip' => null,
            'userErrors' => [['path' => ['input', 'ideaIds', '1'], 'code' => 'INVALID']],
        ]]], $answer);
    }

    public function testAStoreThatIsDownIsAnError(): void
    {
        $down = StandIn::giving(new BrokenPipe(new RuntimeException('out of reach'), 'a step'));

        foreach (
            [
                '{ tripYear(year: 2026) { year } }',
                '{ tripPlan(id: "x") { timeZone } }',
                'mutation { tickTripTodo(tripId: "x", todoId: "t1", isDone: true) { userErrors { code } } }',
                'mutation { setDaysOffAllowance(year: 2026, days: 20) { userErrors { code } } }',
            ] as $query
        ) {
            $answer = self::ask($query, [
                ShowYear::class => $down,
                ShowPlan::class => $down,
                TickTodo::class => $down,
                AllowDaysOff::class => $down,
            ]);
            self::assertIsArray($answer);
            self::assertArrayHasKey('errors', $answer);
        }
    }

    private static function shown(TripPlan $plan, ?string $trail = null): ShownPlan
    {
        if ($trail !== null) {
            $head = $plan->head->fields;
            $plan = new TripPlan($plan->head::fromStore([...$head, 'trailId' => self::TRAIL]), $plan->days);
        }

        return new ShownPlan(new YearTrip(
            PlannedTrip::of(self::trip(), $plan),
            AdventureState::Planned,
            $trail === null ? null : Name::fromTrusted($trail),
        ), $plan);
    }

    private static function trip(): Trip
    {
        return new Trip(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable('2025-12-10T12:00:00Z'),
        );
    }

    /** @param array<class-string, StandIn> $useCases */
    private static function ask(string $query, array $useCases): mixed
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ]);

        return Responses::json($kernel->handle(Requests::json('/graphql/admin', ['query' => $query])));
    }
}
