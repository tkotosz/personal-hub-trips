<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ShowPublicPlans\Data\PublicPlans;
use App\Application\ShowPublicPlans\ShowPublicPlans;
use App\Application\SiteLakeCopy;
use App\Application\SiteLakesCopy;
use App\Application\SiteTrailCopy;
use App\Application\SiteTripCopy;
use App\Domain\AdventureId;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\PickedPhotos;
use App\Domain\Plan\PublicPlan;
use App\Domain\Previews;
use App\Domain\PublicCopy;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Trail;
use App\Domain\Trip;
use App\Domain\Words;
use App\Tests\Support\InventedLake;
use App\Tests\Support\InventedSite;
use App\Tests\Support\WholeSchema;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

use function Safe\json_encode;

/** What visitors of the owner's site can ask, answered from copies made for them. */
final class PublicGraphQLTest extends TestCase
{
    public function testTheCards(): void
    {
        $kernel = self::site(InventedSite::trip(), InventedSite::trail());

        $cards = self::ask($kernel, '{ publicAdventures { slug kind state name from to dayCount distanceMeters'
            . ' cover { small large width height } trail { doneStageCount next { number name } } } }');

        self::assertIsArray($cards['publicAdventures']);
        self::assertSame(['silver-way', 'silver-coast'], array_column($cards['publicAdventures'], 'slug'));
        [$trail, $trip] = $cards['publicAdventures'];
        self::assertIsArray($trail);
        self::assertSame(['TRAIL_ON_FOOT', 'ONGOING', null], [$trail['kind'], $trail['state'], $trail['to']]);
        self::assertSame(['doneStageCount' => 2, 'next' => ['number' => 3, 'name' => 'Gate 3']], $trail['trail']);
        self::assertIsArray($trip);
        self::assertSame(['TRIP', 'FINISHED', null], [$trip['kind'], $trip['state'], $trip['trail']]);
        self::assertSame(['2026-05-01', '2026-05-02', 2], [$trip['from'], $trip['to'], $trip['dayCount']]);
        self::assertIsArray($trip['cover']);
        self::assertSame([400, 300], [$trip['cover']['width'], $trip['cover']['height']]);
        self::assertIsString($trip['cover']['small']);
        self::assertMatchesRegularExpression(
            '~^https://example\.org/pictures/[0-9a-f]{32}/small$~D',
            $trip['cover']['small'],
        );
        self::assertSame(str_replace('small', 'large', $trip['cover']['small']), $trip['cover']['large']);
    }

    public function testAnAddress(): void
    {
        $kernel = self::site(InventedSite::trip(), InventedSite::trail());

        self::assertSame([
            'trip' => ['slug' => 'silver-coast', 'kind' => 'TRIP'],
            'trail' => ['slug' => 'silver-way', 'kind' => 'TRAIL_ON_FOOT'],
            'other' => null,
            'none' => null,
        ], self::ask($kernel, '{ trip: publicAddress(slug: "silver-coast") { slug kind }'
            . ' trail: publicAddress(slug: "silver-way") { slug kind }'
            . ' other: publicAddress(slug: "golden-way") { slug } none: publicAddress(slug: "../etc") { slug } }'));
    }

    public function testAPageIsOfATripOrOfATrail(): void
    {
        $kernel = self::site(InventedSite::trip(), InventedSite::trail());

        self::assertSame(
            ['a' => ['name' => 'Silver Coast'], 'b' => null, 'c' => null, 'd' => ['name' => 'Silver Way']],
            self::ask($kernel, '{ a: publicTrip(slug: "silver-coast") { name } b: publicTrip(slug: "silver-way")'
                . ' { name } c: publicTrail(slug: "silver-coast") { name } d: publicTrail(slug: "silver-way")'
                . ' { name } }'),
        );
    }

    public function testTheMainPhotosAndNoneInTheCopiesOfAnOlderRelease(): void
    {
        $query = '{ publicTrip(slug: "silver-coast") { days { mainPhotoId photos { id } } }'
            . ' publicTrail(slug: "silver-way") { outings { mainPhotoId photos { photo { id } } } } }';
        foreach ([false, true] as $isOlder) {
            $kernel = self::site(InventedSite::trip(1), InventedSite::trail(1), isOlder: $isOlder);
            $answer = self::ask($kernel, $query);

            self::assertIsArray($answer['publicTrip']);
            self::assertIsArray($answer['publicTrip']['days']);
            self::assertIsArray($answer['publicTrip']['days'][0]);
            ['mainPhotoId' => $main, 'photos' => $photos] = $answer['publicTrip']['days'][0];
            self::assertIsArray($photos);
            self::assertSame($isOlder ? null : array_column($photos, 'id')[1], $main);

            self::assertIsArray($answer['publicTrail']);
            self::assertIsArray($answer['publicTrail']['outings']);
            self::assertIsArray($answer['publicTrail']['outings'][0]);
            ['mainPhotoId' => $main, 'photos' => $photos] = $answer['publicTrail']['outings'][0];
            self::assertIsArray($photos);
            self::assertSame($isOlder ? null : array_column(array_column($photos, 'photo'), 'id')[1], $main);
        }
    }

    public function testHowFarDownATripWent(): void
    {
        $kernel = self::site(InventedSite::trip());
        $query = '{ publicTrip(slug: "silver-coast") { elevationLossMeters days { elevationLossMeters } } }';
        $loss = static fn (?float $meters): array => ['elevationLossMeters' => $meters];
        self::assertEquals(
            ['publicTrip' => [...$loss(620.0), 'days' => [$loss(310.0), $loss(310.0)]]],
            self::ask($kernel, $query),
        );

        self::publishOlder($kernel, ['days' => [[]]]);
        self::assertSame(['publicTrip' => [...$loss(null), 'days' => [$loss(null)]]], self::ask($kernel, $query));
    }

    public function testATripOfOneDayTellsItsTimes(): void
    {
        $kernel = self::site(InventedSite::trip(1));
        $query = '{ publicAdventures { heights } publicTrip(slug: "silver-coast") { timeZone cover { takenAt }'
            . ' days { activities { startedAt endedAt } photos { takenAt alongMeters } } } }';
        $told = static fn (?array $heights, ?string $zone, array $activity, array $photos): array => [
            'publicAdventures' => [['heights' => $heights]],
            'publicTrip' => [
                'timeZone' => $zone,
                'cover' => ['takenAt' => null],
                'days' => [['activities' => [$activity], 'photos' => $photos]],
            ],
        ];
        self::assertEquals($told(
            array_fill(0, 100, 120),
            'Europe/London',
            ['startedAt' => '2026-05-01T07:15Z', 'endedAt' => '2026-05-01T09:15Z'],
            [
                ['takenAt' => '2026-05-01T07:15Z', 'alongMeters' => 3000.0],
                ['takenAt' => '2026-05-01T07:16Z', 'alongMeters' => 3000.0],
            ],
        ), self::ask($kernel, $query));

        self::publishOlder($kernel, ['cover' => [[]], 'days' => [['activities' => [[]], 'photos' => [[]]]]]);
        self::assertSame($told(
            null,
            null,
            ['startedAt' => null, 'endedAt' => null],
            [['takenAt' => null, 'alongMeters' => null]],
        ), self::ask($kernel, $query));
    }

    public function testWhichVideosCanBePlayed(): void
    {
        $kernel = self::site(InventedSite::trip());
        $query = '{ publicTrip(slug: "silver-coast") { days { photos { isVideo hasClip } } } }';
        $day = static fn (bool $hasClip): array => ['photos' => [
            ['isVideo' => false, 'hasClip' => false],
            ['isVideo' => true, 'hasClip' => $hasClip],
        ]];
        self::assertSame(['publicTrip' => ['days' => [$day(true), $day(true)]]], self::ask($kernel, $query));

        self::publishOlder($kernel, ['days' => [['photos' => [['isVideo' => true]]]]]);
        self::assertSame(
            ['publicTrip' => ['days' => [['photos' => [['isVideo' => true, 'hasClip' => false]]]]]],
            self::ask($kernel, $query),
        );
    }

    public function testThePreviewOfEach(): void
    {
        $kernel = self::site(InventedSite::trip(), InventedSite::trail());
        $query = '{ a: publicTrip(slug: "silver-coast") { preview cover { id } }'
            . ' b: publicTrail(slug: "silver-way") { preview cover { id } } }';
        $before = self::ask($kernel, $query);
        foreach ($before as $page) {
            self::assertIsArray($page);
            self::assertNull($page['preview'], 'not made yet');
        }

        $previews = $kernel->container()->get(Previews::class);
        $now = InventedSite::later();
        while (($cover = $previews->next($now->modify('-1 minute'), $now)) !== null) {
            $previews->put($cover, 'jpeg');
        }

        foreach (self::ask($kernel, $query) as $page) {
            self::assertIsArray($page);
            self::assertIsArray($page['cover']);
            self::assertIsString($page['cover']['id']);
            self::assertSame("https://example.org/pictures/{$page['cover']['id']}/preview", $page['preview']);
        }
    }

    public function testThePlansSayNoMoreThanFourThings(): void
    {
        $show = StandIn::giving(new PublicPlans([
            new PublicPlan('Autumn', null, '2026-09', 410_000, new DateTimeImmutable('2026-09-10T00:00:00Z')),
        ]));
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines
                => new Pipelines($c)->with([ShowPublicPlans::class => $show]),
        ]);
        $everything = WholeSchema::ofPublic()->selection('PublicPlan');

        self::assertSame('{ name summary month distanceMeters }', $everything);
        self::assertSame(['publicPlans' => [
            ['name' => 'Autumn', 'summary' => null, 'month' => '2026-09', 'distanceMeters' => 410000],
        ]], self::ask($kernel, "{ publicPlans $everything }"));
    }

    public function testWhileNoLakeIsOnTheSite(): void
    {
        $schema = WholeSchema::ofPublic();

        self::assertSame(
            ['publicLakes' => null, 'publicLakePages' => [], 'publicLakePage' => null],
            self::ask(TestContainer::kernel(), '{ publicLakes ' . $schema->selection('PublicLakes')
                . ' publicLakePages ' . $schema->selection('PublicLakePage')
                . ' publicLakePage(slug: "around-mirror-lake") ' . $schema->selection('PublicLakePage') . ' }'),
        );
    }

    public function testTheLakes(): void
    {
        $kernel = self::withLakes(InventedSite::lake());
        $schema = WholeSchema::ofPublic();

        $answer = self::ask($kernel, '{ publicLakes ' . $schema->selection('PublicLakes')
            . ' publicLakePages ' . $schema->selection('PublicLakePage')
            . ' publicLakePage(slug: "around-mirror-lake") ' . $schema->selection('PublicLakePage')
            . ' publicAddress(slug: "around-mirror-lake") { slug kind }'
            . ' publicTrip(slug: "around-mirror-lake") { name } publicTrail(slug: "around-mirror-lake") { name }'
            . ' publicAdventures { slug } }');

        self::assertIsArray($answer['publicLakes']);
        self::assertSame(['Lakes of Northland', 'Ten of them'], [
            $answer['publicLakes']['title'],
            $answer['publicLakes']['text'],
        ]);
        self::assertIsArray($answer['publicLakes']['lakes']);
        self::assertSame(['around-mirror-lake', null], array_column($answer['publicLakes']['lakes'], 'pageSlug'));
        self::assertSame(['Mirror Lake', 'Owl Lake'], array_column($answer['publicLakes']['lakes'], 'name'));

        $page = $answer['publicLakePage'];
        self::assertSame([$page], $answer['publicLakePages'], 'its card is its page');
        self::assertIsArray($page);
        self::assertSame('Around Mirror Lake', $page['name']);
        self::assertIsArray($page['cover']);
        self::assertIsString($page['cover']['id']);
        self::assertSame("https://example.org/pictures/{$page['cover']['id']}/preview", $page['preview']);
        self::assertIsArray($page['laps']);
        self::assertSame(['Fog', 'Walk 1'], array_column($page['laps'], 'name'));

        self::assertSame(['slug' => 'around-mirror-lake', 'kind' => 'LAKE'], $answer['publicAddress']);
        self::assertSame([null, null, []], [
            $answer['publicTrip'],
            $answer['publicTrail'],
            $answer['publicAdventures'],
        ]);
        self::assertStringNotContainsString('secret', json_encode($answer));
    }

    public function testNothingLeadsBackFromALakeToItsId(): void
    {
        $query = '{ publicLakes { lakes { id } } }';
        $answer = Responses::json(self::withLakes(InventedSite::lake())
            ->handle(Requests::json('/graphql/public', ['query' => $query])));

        self::assertIsArray($answer);
        self::assertArrayNotHasKey('data', $answer);
    }

    public function testNothingOfTheOwnersSideCanBeAsked(): void
    {
        $kernel = self::site(InventedSite::trip());

        foreach (['{ trips { id } }', 'mutation { takeOffSite(id: "x") { site { slug } } }'] as $query) {
            $answer = Responses::json($kernel->handle(Requests::json('/graphql/public', ['query' => $query])));
            self::assertIsArray($answer);
            self::assertArrayNotHasKey('data', $answer);
        }
        self::assertSame(400, $kernel->handle(Requests::json('/graphql/public', ['no' => 'query']))->getStatusCode());
    }

    public function testTheLargestAnswersThereCanBe(): void
    {
        [$days, $photos, $outings] = [Period::LONGEST, PickedPhotos::MOST, 60];
        $kernel = self::site(
            InventedSite::trip($days, $photos),
            InventedSite::trail($outings, $photos),
            days: $outings,
            photos: $photos,
        );
        $schema = WholeSchema::ofPublic();
        $before = memory_get_usage();
        memory_reset_peak_usage();

        // everything the schema has: a field without a value where one has to be is an error
        $trip = self::ask($kernel, '{ publicTrip(slug: "silver-coast") ' . $schema->selection('PublicTrip') . ' }');
        self::assertIsArray($trip['publicTrip']);
        self::assertIsArray($trip['publicTrip']['days']);
        self::assertCount($days, $trip['publicTrip']['days']);
        self::assertSame(array_fill(0, $days, $photos), array_map(
            static fn (mixed $day): int => is_array($day) && is_array($day['photos']) ? count($day['photos']) : 0,
            $trip['publicTrip']['days'],
        ));

        $trail = self::ask($kernel, '{ publicTrail(slug: "silver-way") ' . $schema->selection('PublicTrail') . ' }');
        self::assertIsArray($trail['publicTrail']);
        self::assertIsArray($trail['publicTrail']['outings']);
        self::assertCount($outings, $trail['publicTrail']['outings']);
        // the service has 128 MB
        self::assertLessThan(90 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testTheLargestPageOfALake(): void
    {
        [$laps, $photos] = [60, PickedPhotos::MOST];
        $kernel = self::withLakes(InventedSite::lake($laps, $photos), $laps, $photos);
        $everything = WholeSchema::ofPublic()->selection('PublicLakePage');
        $before = memory_get_usage();
        memory_reset_peak_usage();

        $answer = self::ask($kernel, "{ publicLakePages $everything }");

        self::assertIsArray($answer['publicLakePages']);
        self::assertIsArray($answer['publicLakePages'][0]);
        self::assertIsArray($answer['publicLakePages'][0]['laps']);
        self::assertCount($laps, $answer['publicLakePages'][0]['laps']);
        // the service has 128 MB, and the pages of all lakes are asked at once: far more laps than somebody rides
        self::assertLessThan(45 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testEveryFieldOfTheCards(): void
    {
        $kernel = self::site(InventedSite::trip(), InventedSite::trail());

        $all = self::ask($kernel, '{ publicAdventures ' . WholeSchema::ofPublic()->selection('PublicAdventure') . ' }');
        self::assertIsArray($all['publicAdventures']);
        self::assertCount(2, $all['publicAdventures']);
    }

    public function testEachPageCanBeAskedAsAWhole(): void
    {
        $schema = WholeSchema::ofPublic();

        // the gateway for visitors refuses what costs more than 5000
        self::assertSame(1624, $schema->costOf('PublicTrip'));
        self::assertSame(3855, $schema->costOf('PublicTrail'));
        $cards = $schema->sizeOf('Query', 'publicAdventures') * $schema->costOf('PublicAdventure');
        self::assertSame(1380, $cards);
        self::assertSame(10, $schema->sizeOf('Query', 'publicPlans') * $schema->costOf('PublicPlan'));
        self::assertSame(41, $schema->costOf('PublicLakes'));
        self::assertSame(1245, $schema->costOf('PublicLakePage'));
        // these are numbers and words, which cost nothing
        self::assertEqualsCanonicalizing([
            'PublicTrailProgress.heights', 'PublicStageShare.doneShares', 'PublicActivity.route',
            'PublicActivity.heights', 'PublicTrailStage.heights', 'PublicOuting.stages', 'PublicAdventure.heights',
        ], $schema->listsWithoutASize());
    }

    /**
     * The service with these on the owner's site.
     *
     * @param bool $isOlder whether a release without main photos made the copies
     */
    private static function site(
        Trip $trip,
        ?Trail $trail = null,
        int $days = 2,
        int $photos = 2,
        bool $isOlder = false,
    ): Kernel {
        $kernel = TestContainer::kernel();
        $pages = $kernel->container()->get(SitePages::class);
        $source = InventedSite::source($days, $photos);
        foreach (array_filter([$trip, $trail]) as $adventure) {
            self::assertTrue($pages->keep(InventedSite::page($adventure), static fn (): ?PublicCopy => null));
            $page = array_last($pages->all());
            self::assertNotNull($page);
            $copy = $adventure instanceof Trip
                ? SiteTripCopy::of($adventure, $page, $source, InventedSite::later())
                : SiteTrailCopy::of(
                    $adventure,
                    InventedSite::line($days + 1),
                    $page,
                    $source,
                    InventedSite::later(),
                );
            if ($isOlder && $copy !== null) {
                $content = self::withoutMainPhotos($copy->content);
                $copy = new PublicCopy($copy->card, $content, $copy->position, $copy->pictures, $copy->cover);
            }
            $pages->publish($page, $page->state, $source, $copy, InventedSite::later());
        }

        return $kernel;
    }

    /** The service with the page of this lake on the owner's site, and a list with that one and another. */
    private static function withLakes(Lake $lake, int $laps = 2, int $photos = 2): Kernel
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $pages = $container->get(SitePages::class);
        $now = InventedSite::later();
        $source = InventedSite::lakeSource($laps, $photos);
        self::assertTrue($pages->keep(InventedSite::page($lake), static fn (): ?PublicCopy => null));
        $page = $pages->of(AdventureId::of($lake));
        self::assertNotNull($page);
        $copy = SiteLakeCopy::of($lake, $page, $source, new LapFinder(), $now);
        $pages->publish($page, $page->state, $source, $copy, $now);
        $cover = $copy?->cover();
        if ($cover !== null) {
            $container->get(Previews::class)->put($cover, 'jpeg');
        }

        $list = new SiteLakeList(Name::fromTrusted('Lakes of Northland'), Words::fromTrusted('Ten of them'), true);
        $lakes = $container->get(SiteLakes::class);
        $all = [$lake, InventedLake::named('Owl Lake', 9_000)];
        $make = static fn (SiteSource $source): ?array
            => SiteLakesCopy::of($list, $all, $source, new LapFinder(), $now);
        $lakes->save($list, $make);
        $lakes->publish($source, $make, $now);

        return $kernel;
    }

    /** @param array<string, mixed> $content of a copy an older release made */
    private static function publishOlder(Kernel $kernel, array $content): void
    {
        $pages = $kernel->container()->get(SitePages::class);
        $page = array_last($pages->all());
        self::assertNotNull($page);
        $copy = new PublicCopy([], $content, '1', [], null);
        $pages->publish($page, null, InventedSite::source(), $copy, InventedSite::later());
    }

    /**
     * @template K of array-key
     * @param array<K, mixed> $of
     * @return array<K, mixed>
     */
    private static function withoutMainPhotos(array $of): array
    {
        unset($of['mainPhotoId']);

        return array_map(
            static fn (mixed $value): mixed => is_array($value) ? self::withoutMainPhotos($value) : $value,
            $of,
        );
    }

    /** @return array<array-key, mixed> the data: there are no errors */
    private static function ask(Kernel $kernel, string $query): array
    {
        $answer = Responses::json($kernel->handle(Requests::json('/graphql/public', ['query' => $query])));
        self::assertIsArray($answer);
        self::assertSame(['data'], array_keys($answer));
        self::assertIsArray($answer['data']);

        return $answer['data'];
    }
}
