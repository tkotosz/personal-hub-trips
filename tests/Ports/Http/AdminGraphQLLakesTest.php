<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddLap\AddLap;
use App\Application\AddLap\Data\LapToAdd;
use App\Application\ChangeLap\ChangeLap;
use App\Application\ChangeLap\Data\LapChange;
use App\Application\ChooseLapPhotos\ChooseLapPhotos;
use App\Application\ChooseLapPhotos\Data\LapPhotos;
use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\Data\RemovedLake;
use App\Application\RemoveLake\RemoveLake;
use App\Application\SaveLake\Data\LakeToSave;
use App\Application\SaveLake\SaveLake;
use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SaveLakeList\SaveLakeList;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ReadModel\ShownLap;
use App\Application\ShowLakes\ShowLakes;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Application\SuggestSlug\SuggestSlug;
use App\Domain\Activities;
use App\Domain\AdventureId;
use App\Domain\DrawnLake;
use App\Domain\DrawnLap;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\LapFinder;
use App\Domain\Name;
use App\Domain\NoSuchLake;
use App\Domain\Photo;
use App\Domain\Site;
use App\Domain\SiteLakeList;
use App\Domain\SitePage;
use App\Domain\Slug;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\RandomUuid;
use App\Tests\Support\InventedLake;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** What the owner's schema says about lakes and laps, stand-ins in place of the use cases. */
final class AdminGraphQLLakesTest extends TestCase
{
    private const string SUMS = 'sums { count distanceMeters durationSeconds fastestSeconds elevationGainMeters'
        . ' firstFrom firstTo lastTo rideMeters }';
    private const string LAP = '{ id name title from to dayCount startsAt endsAt activityIds distanceMeters'
        . ' durationSeconds elevationGainMeters rideMeters route isFastest notFastestBecause isByHand isOffSite';

    public function testTheListOfThem(): void
    {
        $lake = InventedLake::with();
        $show = StandIn::giving(new ShownLakes(
            new SiteLakeList(Name::fromTrusted('Lakes around Northtown'), Words::none(), true),
            [self::shown($lake)],
        ));
        $query = '{ lakes { title text isOnSite siteUrl lakes { id name loopMeters timeZone text outline way hasPage'
            . ' spot { id } site { slug } ' . self::SUMS . ' } } }';

        self::assertSame(['data' => ['lakes' => [
            'title' => 'Lakes around Northtown',
            'text' => null,
            'isOnSite' => true,
            'siteUrl' => 'https://example.org/lakes',
            'lakes' => [[
                'id' => $lake->id->asString(),
                'name' => 'Mirror Lake',
                'loopMeters' => 11_000,
                'timeZone' => 'Europe/London',
                'text' => 'Once around the water',
                'outline' => $lake->outline,
                'way' => ['suggested'],
                'hasPage' => true,
                'spot' => ['id' => 'spot-1'],
                'site' => null,
                'sums' => [
                    'count' => 0,
                    'distanceMeters' => 0,
                    'durationSeconds' => 0,
                    'fastestSeconds' => null,
                    'elevationGainMeters' => null,
                    'firstFrom' => null,
                    'firstTo' => null,
                    'lastTo' => null,
                    'rideMeters' => null,
                ],
            ]],
        ]]], self::ask($query, [ShowLakes::class => $show]));
        self::assertEquals(new LakesQuery(null, false, false), $show->received());
    }

    public function testAHubWithoutASite(): void
    {
        $kernel = TestContainer::kernel([Site::class => new Site('')]);

        self::assertSame(
            ['data' => ['lakes' => ['title' => 'Lakes', 'isOnSite' => false, 'siteUrl' => null, 'lakes' => []]]],
            Responses::json($kernel->handle(Requests::json('/graphql/admin', [
                'query' => '{ lakes { title isOnSite siteUrl lakes { id } } }',
            ]))),
        );
    }

    public function testALakeWithItsLaps(): void
    {
        $lap = InventedLake::lap('r1', 'r2')
            ->titled(Words::fromTrusted('In two days'))
            ->notTheFastest(Words::fromTrusted('A gap'));
        $fast = InventedLake::lap('r3');
        $none = InventedLake::leftOut('r4');
        $lake = InventedLake::with($lap, $fast, $none);
        $site = new SitePage(
            AdventureId::of($lake),
            Slug::fromTrusted('around-mirror-lake'),
            true,
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
            'key',
            null,
        );
        $query = '{ lake(id: "x") { way ' . self::SUMS . ' site { url withNotes source { name } } laps '
            . self::LAP . ' photos { id } photoCount } leftOut ' . self::LAP . ' } } }';

        $answer = self::ask($query, [ShowLakes::class => StandIn::giving(new ShownLakes(
            new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), false),
            [self::shown($lake, $site)],
        ))]);

        $inTwoDays = [
            'id' => $lap->id->asString(),
            'name' => 'In two days',
            'title' => 'In two days',
            'from' => '2026-05-01',
            'to' => '2026-05-02',
            'dayCount' => 2,
            'startsAt' => '2026-05-01T08:30:00.000Z',
            'endsAt' => '2026-05-02T10:10:01.000Z',
            'activityIds' => ['r1', 'r2'],
            'distanceMeters' => 24_000,
            'durationSeconds' => 4800,
            'elevationGainMeters' => 100,
            'rideMeters' => null,
            'route' => ['way of r1', 'way of r2'],
            'isFastest' => false,
            'notFastestBecause' => 'A gap',
            'isByHand' => false,
            'isOffSite' => true,
        ];
        $inOne = [
            ...$inTwoDays,
            'id' => $fast->id->asString(),
            'name' => 'Ride r3',
            'title' => null,
            'from' => '2026-06-01',
            'to' => '2026-06-01',
            'dayCount' => 1,
            'startsAt' => '2026-06-01T08:30:00.000Z',
            'endsAt' => '2026-06-01T10:10:01.000Z',
            'activityIds' => ['r3'],
            'distanceMeters' => 12_000,
            'durationSeconds' => 2400,
            'elevationGainMeters' => 50,
            'route' => ['way of r3'],
            'isFastest' => true,
            'notFastestBecause' => null,
            'isOffSite' => false,
        ];
        self::assertSame(['data' => ['lake' => [
            'way' => ['way of r3'],
            'sums' => [
                'count' => 2,
                'distanceMeters' => 36_000,
                'durationSeconds' => 7200,
                'fastestSeconds' => 2400,
                'elevationGainMeters' => 50,
                'firstFrom' => '2026-05-01',
                'firstTo' => '2026-05-02',
                'lastTo' => '2026-06-01',
                'rideMeters' => null,
            ],
            'site' => [
                'url' => 'https://example.org/adventures/around-mirror-lake',
                'withNotes' => true,
                'source' => null,
            ],
            'laps' => [
                [...$inTwoDays, 'photos' => [['id' => 'p1']], 'photoCount' => 7],
                [...$inOne, 'photos' => [['id' => 'p1']], 'photoCount' => 7],
            ],
            'leftOut' => [[
                ...$inOne,
                'id' => $none->id->asString(),
                'name' => 'Ride r4',
                'from' => '2026-06-02',
                'to' => '2026-06-02',
                'startsAt' => '2026-06-02T08:30:00.000Z',
                'endsAt' => '2026-06-02T10:10:01.000Z',
                'activityIds' => ['r4'],
                'route' => ['way of r4'],
                'isFastest' => false,
            ]],
        ]]], $answer);
    }

    /** @return iterable<string, array{string, LakesQuery}> */
    public static function questions(): iterable
    {
        yield 'no photos' => ['lake(id: "x") { laps { id } }', new LakesQuery('x', false, false)];
        yield 'photos' => ['lake(id: "x") { laps { photos { id } } }', new LakesQuery('x', true, false)];
        yield 'how many' => ['lake(id: "x") { laps { photoCount } }', new LakesQuery('x', false, true)];
        yield 'of those left out' => ['lake(id: "x") { leftOut { photoCount } }', new LakesQuery('x', false, true)];
        yield 'of both' => [
            'lake(id: "x") { laps { photoCount } leftOut { photos { id } } }',
            new LakesQuery('x', true, true),
        ];
        yield 'of all lakes' => ['lakes { lakes { laps { photos { id } } } }', new LakesQuery(null, true, false)];
    }

    #[DataProvider('questions')]
    public function testPhotosAreAskedForOnlyWhenTheyAreWanted(string $field, LakesQuery $query): void
    {
        $show = StandIn::giving(new ShownLakes(new SiteLakeList(Name::fromTrusted('L'), Words::none(), false), []));

        self::ask("{ $field }", [ShowLakes::class => $show]);

        self::assertEquals($query, $show->received());
    }

    public function testAFragmentAsksForThemToo(): void
    {
        $show = StandIn::giving(new NoSuchLake());

        self::ask(
            '{ lake(id: "x") { ...Page } } fragment Page on Lake { laps { ...Lap } }'
                . ' fragment Lap on LakeLap { photoCount }',
            [ShowLakes::class => $show],
        );

        self::assertEquals(new LakesQuery('x', false, true), $show->received());
    }

    public function testNoSuchLake(): void
    {
        self::assertSame(
            ['data' => ['lake' => null]],
            self::ask('{ lake(id: "x") { name } }', [ShowLakes::class => StandIn::giving(new NoSuchLake())]),
        );
    }

    /** @return iterable<string, array{string, string, array<string, mixed>, class-string, object}> */
    public static function changes(): iterable
    {
        yield 'a new one' => [
            'saveLake',
            'SaveLakeInput',
            ['name' => 'Mirror Lake', 'loopMeters' => 11_000.5, 'timeZone' => 'Europe/London', 'fileId' => 'f1'],
            SaveLake::class,
            new LakeToSave(null, 'Mirror Lake', 11_000.5, 'Europe/London', fileId: 'f1'),
        ];
        yield 'the rest of one' => [
            'saveLake',
            'SaveLakeInput',
            ['id' => 'x', 'loopMeters' => 9000, 'text' => '', 'spotId' => 'spot-1', 'hasPage' => false],
            SaveLake::class,
            new LakeToSave('x', loopMeters: 9000.0, text: '', spotId: 'spot-1', hasPage: false),
        ];
        yield 'a lap' => [
            'addLap',
            'AddLapInput',
            ['lakeId' => 'x', 'activityIds' => ['r1', 'r2']],
            AddLap::class,
            new LapToAdd('x', ['r1', 'r2']),
        ];
        yield 'that was none' => [
            'changeLap',
            'ChangeLapInput',
            ['lakeId' => 'x', 'lapId' => 'l', 'isLap' => false],
            ChangeLap::class,
            new LapChange('x', 'l', isLap: false),
        ];
        yield 'what it is called, and why it is no record' => [
            'changeLap',
            'ChangeLapInput',
            ['lakeId' => 'x', 'lapId' => 'l', 'title' => 'In the fog', 'notFastestBecause' => ''],
            ChangeLap::class,
            new LapChange('x', 'l', null, 'In the fog', ''),
        ];
        yield 'photos' => [
            'chooseLapPhotos',
            'ChooseLapPhotosInput',
            ['lakeId' => 'x', 'lapId' => 'l', 'photoIds' => ['p1']],
            ChooseLapPhotos::class,
            new LapPhotos('x', 'l', ['p1']),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param class-string $useCase
     */
    #[DataProvider('changes')]
    public function testChanges(string $field, string $type, array $input, string $useCase, object $command): void
    {
        $lake = InventedLake::with();
        $done = StandIn::giving($lake);
        $show = StandIn::giving(new ShownLakes(
            new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), false),
            [self::shown($lake)],
        ));
        $query = "mutation (\$input: $type!) { $field(input: \$input)"
            . ' { lake { name laps { photoCount } } userErrors { path code message } } }';

        self::assertSame(
            ['data' => [$field => ['lake' => ['name' => 'Mirror Lake', 'laps' => []], 'userErrors' => []]]],
            self::ask($query, [$useCase => $done, ShowLakes::class => $show], $input),
        );
        self::assertEquals($command, $done->received());
        self::assertEquals(new LakesQuery($lake->id->asString(), false, true), $show->received());

        $id = isset($input['lakeId']) ? 'lakeId' : 'id';
        self::assertSame(
            ['data' => [$field => ['lake' => null, 'userErrors' => [
                ['path' => ['input', $id], 'code' => 'NOT_FOUND', 'message' => 'There is no such lake.'],
            ]]]],
            self::ask($query, [$useCase => StandIn::giving(new NoSuchLake())], $input),
        );
        self::assertSame(
            ['data' => [$field => ['lake' => null, 'userErrors' => [
                ['path' => ['input', 'name'], 'code' => 'INVALID', 'message' => 'No.'],
            ]]]],
            self::ask($query, [$useCase => StandIn::giving(new InvalidValue('name', 'INVALID', 'No.'))], $input),
        );
    }

    public function testRemovingOne(): void
    {
        $id = RandomUuid::next();
        $remove = StandIn::giving(new RemovedLake($id));
        $query = 'mutation { removeLake(id: "x") { removedId userErrors { path code } } }';

        self::assertSame(
            ['data' => ['removeLake' => ['removedId' => $id->asString(), 'userErrors' => []]]],
            self::ask($query, [RemoveLake::class => $remove]),
        );
        self::assertEquals(new LakeToRemove('x'), $remove->received());
        self::assertSame(
            ['data' => ['removeLake' => ['removedId' => null, 'userErrors' => [
                ['path' => ['id'], 'code' => 'NOT_FOUND'],
            ]]]],
            self::ask($query, [RemoveLake::class => StandIn::giving(new NoSuchLake())]),
        );
    }

    public function testWhatItsAddressWouldBe(): void
    {
        $shown = self::shown(InventedLake::with());
        $suggest = StandIn::giving(Slug::fromTrusted('around-mirror-lake'));

        self::assertSame(
            ['data' => ['lake' => ['siteSlug' => 'around-mirror-lake']]],
            self::ask('{ lake(id: "x") { siteSlug } }', [
                ShowLakes::class => StandIn::giving(new ShownLakes(
                    new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), false),
                    [$shown],
                )),
                SuggestSlug::class => $suggest,
            ]),
        );
        self::assertEquals(new SlugQuery($shown), $suggest->received());
    }

    public function testSavingTheList(): void
    {
        $list = new SiteLakeList(Name::fromTrusted('Lakes around Northtown'), Words::none(), true);
        $save = StandIn::giving($list);
        $show = StandIn::giving(new ShownLakes($list, [self::shown(InventedLake::with())]));
        $query = 'mutation ($input: SaveLakeListInput!) { saveLakeList(input: $input)'
            . ' { lakes { title isOnSite lakes { laps { photoCount } } } userErrors { path code message } } }';
        $input = ['title' => 'Lakes around Northtown', 'text' => 'Two so far', 'isOnSite' => true];

        self::assertSame(
            ['data' => ['saveLakeList' => [
                'lakes' => [
                    'title' => 'Lakes around Northtown',
                    'isOnSite' => true,
                    'lakes' => [['laps' => []]],
                ],
                'userErrors' => [],
            ]]],
            self::ask($query, [SaveLakeList::class => $save, ShowLakes::class => $show], $input),
        );
        self::assertEquals(new LakeListToSave('Lakes around Northtown', 'Two so far', true), $save->received());
        self::assertEquals(new LakesQuery(null, false, true), $show->received());
        self::assertSame(
            ['data' => ['saveLakeList' => ['lakes' => null, 'userErrors' => [
                ['path' => ['input', 'isOnSite'], 'code' => 'NO_SITE', 'message' => 'No.'],
            ]]]],
            self::ask($query, [
                SaveLakeList::class => StandIn::giving(new InvalidValue('isOnSite', 'NO_SITE', 'No.')),
            ], $input),
        );
    }

    public function testAServiceThatIsDownIsAnError(): void
    {
        $activities = new InMemoryActivities();
        $activities->isReachable = false;
        $kernel = TestContainer::kernel([Activities::class => $activities]);
        $kernel->container()->get(Lakes::class)->add(InventedLake::with());

        $answer = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ lakes { title } }',
        ])));

        self::assertIsArray($answer);
        self::assertArrayHasKey('errors', $answer);
    }

    /** Each of its laps shows one photo of seven. */
    private static function shown(Lake $lake, ?SitePage $site = null): ShownLake
    {
        $drawn = DrawnLake::of($lake, [
            InventedLake::ride('r1', '2026-05-01T09:00:00Z'),
            InventedLake::ride('r2', '2026-05-02T09:00:00Z', isOffSite: true),
            InventedLake::ride('r3', '2026-06-01T09:00:00Z'),
            InventedLake::ride('r4', '2026-06-02T09:00:00Z'),
        ], new LapFinder());
        $takenAt = new DateTimeImmutable('2026-05-01T09:10:00Z');
        $photo = new Photo(HubId::fromTrusted('p1'), $takenAt, false, null, 400, 300);
        $show = static fn (DrawnLap $lap): ShownLap
            => new ShownLap($lap, [new ShownPhoto($photo, Words::none(), null)], 7);

        return new ShownLake(
            $lake,
            $drawn,
            array_map($show, $drawn->laps),
            array_map($show, $drawn->leftOut),
            $site,
        );
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $input
     */
    private static function ask(string $query, array $useCases, array $input = []): mixed
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ]);

        return Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => $query,
            'variables' => $input === [] ? [] : ['input' => $input],
        ])));
    }
}
