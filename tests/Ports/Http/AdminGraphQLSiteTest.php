<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ShowOnSite\Data\AdventureToShow;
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
        . ' { site { url slug withNotes publishedAt } userErrors { path code message } } }';
    private const string TAKE = 'mutation { takeOffSite(id: "x") { site { slug } userErrors { path code } } }';
    private const array PAGE = [
        'url' => 'https://example.org/adventures/silver-coast',
        'slug' => 'silver-coast',
        'withNotes' => true,
        'publishedAt' => '2026-12-10T12:00:00.000Z',
    ];

    public function testPuttingItOn(): void
    {
        $put = StandIn::giving(InventedSite::page(InventedSite::trip()));

        self::assertSame(
            ['showOnSite' => ['site' => self::PAGE, 'userErrors' => []]],
            self::ask(self::PUT, [ShowOnSite::class => $put], ['id' => 'x']),
        );
        self::assertEquals(new AdventureToShow('x', null, true), $put->received());

        self::ask(self::PUT, [ShowOnSite::class => $put], ['id' => 'x', 'slug' => 'by-the-sea', 'withNotes' => false]);
        self::assertEquals(new AdventureToShow('x', 'by-the-sea', false), $put->received());
    }

    public function testWhatIsWrongWithIt(): void
    {
        self::assertSame(['showOnSite' => ['site' => null, 'userErrors' => [
            ['path' => ['input', 'slug'], 'code' => 'SLUG_TAKEN', 'message' => 'Another has it.'],
        ]]], self::ask(self::PUT, [
            ShowOnSite::class => StandIn::giving(new InvalidValue('slug', 'SLUG_TAKEN', 'Another has it.')),
        ], ['id' => 'x']));
        self::assertSame(['showOnSite' => ['site' => null, 'userErrors' => [
            ['path' => ['input', 'id'], 'code' => 'NOT_FOUND', 'message' => 'There is no such trip or trail.'],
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
    }

    public function testTakingItOff(): void
    {
        $take = StandIn::giving(AdventureId::of(InventedSite::trip()));

        self::assertSame(
            ['takeOffSite' => ['site' => null, 'userErrors' => []]],
            self::ask(self::TAKE, [TakeOffSite::class => $take]),
        );
        self::assertEquals(new AdventureToHide('x'), $take->received());
        self::assertSame(
            ['takeOffSite' => ['site' => null, 'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']]]],
            self::ask(self::TAKE, [TakeOffSite::class => StandIn::giving(new NoSuchAdventure())]),
        );
    }

    public function testWhereATripIs(): void
    {
        $query = '{ trip(id: "x") { site { url slug withNotes publishedAt } siteSlug } }';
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
        $shown = new ShownTrail($trail, $line, $progress, [], [], [], null, InventedSite::page($trail));

        self::assertSame(
            ['trail' => [
                'site' => ['url' => 'https://example.org/adventures/silver-way'],
                'siteSlug' => 'silver-way',
            ]],
            self::ask('{ trail(id: "x") { site { url } siteSlug } }', [ShowTrail::class => StandIn::giving($shown)]),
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
