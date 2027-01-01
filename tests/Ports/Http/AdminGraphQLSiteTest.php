<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SaveLakeList\SaveLakeList;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\NamedSource;
use App\Application\ShowOnSite\Data\OnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ShowTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Application\TakeOffSite\TakeOffSite;
use App\Domain\AdventureId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchAdventure;
use App\Domain\Site;
use App\Domain\SiteLakeList;
use App\Domain\TrailProgress;
use App\Tests\Support\InventedSite;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** What the owner's schema says about their site, stand-ins in place of the use cases. */
final class AdminGraphQLSiteTest extends TestCase
{
    private const string PUT = 'mutation ($input: ShowOnSiteInput!) { showOnSite(input: $input)'
        . ' { site { url slug withNotes publishedAt source { name url } } isPending'
        . ' userErrors { path code message } } }';
    private const string TAKE = 'mutation { takeOffSite(id: "x")'
        . ' { site { slug } isPending userErrors { path code } } }';
    private const array CLUB = ['name' => 'Lantern Club', 'url' => 'https://lanterns.example.org/'];
    private const array PAGE = [
        'url' => 'https://example.org/adventures/silver-coast',
        'slug' => 'silver-coast',
        'withNotes' => true,
        'publishedAt' => '2026-12-10T12:00:00.000Z',
        'source' => null,
    ];

    public function testPuttingItOn(): void
    {
        $put = StandIn::giving(new OnSite(InventedSite::page(InventedSite::trip()), false));

        self::assertSame(
            ['showOnSite' => ['site' => self::PAGE, 'isPending' => false, 'userErrors' => []]],
            self::ask(self::PUT, [ShowOnSite::class => $put], ['id' => 'x']),
        );
        self::assertEquals(new AdventureToShow('x', null, true, null, null), $put->received());

        self::ask(self::PUT, [ShowOnSite::class => $put], [
            'id' => 'x',
            'slug' => 'by-the-sea',
            'withNotes' => false,
            'photos' => ['p1', 'p2'],
        ]);
        self::assertEquals(new AdventureToShow('x', 'by-the-sea', false, null, ['p1', 'p2']), $put->received());
    }

    public function testWhatFollowsWhenTheOtherServicesAnswer(): void
    {
        $put = StandIn::giving(new OnSite(InventedSite::page(InventedSite::trip()), isPending: true));

        self::assertSame(
            ['showOnSite' => ['site' => self::PAGE, 'isPending' => true, 'userErrors' => []]],
            self::ask(self::PUT, [ShowOnSite::class => $put], ['id' => 'x']),
        );
    }

    public function testNamingWhoMadeATrail(): void
    {
        $put = StandIn::giving(new OnSite(InventedSite::page(InventedSite::trail()), false));

        $answer = self::ask(self::PUT, [ShowOnSite::class => $put], ['id' => 'x', 'source' => self::CLUB]);

        $named = new NamedSource(...self::CLUB);
        self::assertEquals(new AdventureToShow('x', null, true, $named, null), $put->received());
        self::assertSame(['showOnSite' => ['site' => [
            ...self::PAGE,
            'url' => 'https://example.org/adventures/silver-way',
            'slug' => 'silver-way',
            'source' => self::CLUB,
        ], 'isPending' => false, 'userErrors' => []]], $answer);
    }

    public function testWhatIsWrongWithIt(): void
    {
        self::assertSame(['showOnSite' => ['site' => null, 'isPending' => false, 'userErrors' => [
            ['path' => ['input', 'slug'], 'code' => 'SLUG_TAKEN', 'message' => 'Another has it.'],
        ]]], self::ask(self::PUT, [
            ShowOnSite::class => StandIn::giving(new InvalidValue('slug', 'SLUG_TAKEN', 'Another has it.')),
        ], ['id' => 'x']));
        self::assertSame(['showOnSite' => ['site' => null, 'isPending' => false, 'userErrors' => [
            ['path' => ['input', 'id'], 'code' => 'NOT_FOUND', 'message' => 'There is no such trip, trail or lake.'],
        ]]], self::ask(self::PUT, [
            ShowOnSite::class => StandIn::giving(new NoSuchAdventure()),
        ], ['id' => 'x']));
    }

    public function testAHubWithoutASite(): void
    {
        $kernel = TestContainer::kernel([Site::class => new Site('')]);

        $answer = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { showOnSite(input: { id: "x" }) { userErrors { path code } } }',
        ])));

        self::assertSame(['data' => ['showOnSite' => ['userErrors' => [
            ['path' => ['input', 'id'], 'code' => 'NO_SITE'],
        ]]]], $answer);
        $save = static fn (bool $isOnSite): mixed => $kernel->container()->get(Pipelines::class)
            ->run(SaveLakeList::class, new LakeListToSave('Lakes', null, $isOnSite));
        $refused = $save(true);
        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame(['isOnSite', 'NO_SITE'], [$refused->field, $refused->code]);
        self::assertInstanceOf(SiteLakeList::class, $save(false), 'its title can be changed all the same');
    }

    public function testTakingItOff(): void
    {
        $take = StandIn::giving(AdventureId::of(InventedSite::trip()));

        self::assertSame(
            ['takeOffSite' => ['site' => null, 'isPending' => false, 'userErrors' => []]],
            self::ask(self::TAKE, [TakeOffSite::class => $take]),
        );
        self::assertEquals(new AdventureToHide('x'), $take->received());
        self::assertSame(
            ['takeOffSite' => ['site' => null, 'isPending' => false, 'userErrors' => [
                ['path' => ['id'], 'code' => 'NOT_FOUND'],
            ]]],
            self::ask(self::TAKE, [TakeOffSite::class => StandIn::giving(new NoSuchAdventure())]),
        );
    }

    public function testWhereATripIs(): void
    {
        $query = '{ trip(id: "x") { site { url slug withNotes publishedAt source { name url } } siteSlug } }';
        $trip = InventedSite::trip();

        self::assertSame(['trip' => ['site' => null, 'siteSlug' => 'silver-coast-2026']], self::ask($query, [
            ShowTrip::class => StandIn::giving(new ShownTrip($trip, [], null)),
        ]));
        self::assertSame(['trip' => ['site' => self::PAGE, 'siteSlug' => 'silver-coast-2026']], self::ask($query, [
            ShowTrip::class => StandIn::giving(new ShownTrip($trip, [], null, null, InventedSite::page($trip))),
        ]));
    }

    public function testWhereATrailIs(): void
    {
        $trail = InventedSite::trail();
        $line = InventedSite::line();
        $progress = TrailProgress::of($line, []);
        $page = InventedSite::page($trail);
        $query = '{ trail(id: "x") { site { url source { name url } } siteSlug siteSource { name url } } }';

        self::assertSame(
            ['trail' => [
                'site' => ['url' => 'https://example.org/adventures/silver-way', 'source' => self::CLUB],
                'siteSlug' => 'silver-way',
                'siteSource' => self::CLUB,
            ]],
            self::ask($query, [ShowTrail::class => StandIn::giving(
                new ShownTrail($trail, $line, $progress, [], [], [], null, $page, $page->source),
            )]),
        );
        self::assertSame(
            ['trail' => ['site' => null, 'siteSlug' => 'silver-way', 'siteSource' => null]],
            self::ask($query, [ShowTrail::class => StandIn::giving(
                new ShownTrail($trail, $line, $progress, [], [], [], null),
            )]),
        );
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $input
     * @return array<array-key, mixed>
     */
    private static function ask(string $query, array $useCases, array $input = []): array
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ]);
        $answer = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => $query,
            'variables' => $input === [] ? [] : ['input' => $input],
        ])));
        self::assertIsArray($answer);
        self::assertSame(['data'], array_keys($answer));
        self::assertIsArray($answer['data']);

        return $answer['data'];
    }
}
