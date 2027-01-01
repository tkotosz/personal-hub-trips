<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SaveLakeList\SaveLakeList;
use App\Application\SiteCopies;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Photo;
use App\Domain\Previews;
use App\Domain\PublicPages;
use App\Domain\Renewals;
use App\Domain\Shares;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SitePages;
use App\Domain\Trails;
use App\Domain\Trips;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Json;
use App\Infrastructure\Postgres\PostgresLakes;
use App\Infrastructure\Postgres\PostgresPreviews;
use App\Infrastructure\Postgres\PostgresPublicPages;
use App\Infrastructure\Postgres\PostgresRenewals;
use App\Infrastructure\Postgres\PostgresShares;
use App\Infrastructure\Postgres\PostgresSiteLakes;
use App\Infrastructure\Postgres\PostgresSitePages;
use App\Infrastructure\Postgres\PostgresTrails;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Tests\Support\InventedSite;
use App\Tests\Support\InventedTrail;
use App\Tests\Support\PostgresSchema;
use App\Tests\TestContainer;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Safe\DateTimeImmutable;
use Turnout\Console\Console;
use Turnout\Kernel;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** The owner's site from the owner's side to the visitors', through HTTP and on PostgreSQL. */
final class SiteTest extends TestCase
{
    private static ?PostgresSchema $schema = null;
    private Kernel $kernel;

    protected function setUp(): void
    {
        self::$schema = PostgresSchema::create();
        $this->kernel = TestContainer::kernel([
            PDO::class => self::$schema->pdo,
            Trips::class => PostgresTrips::class,
            Trails::class => PostgresTrails::class,
            Lakes::class => PostgresLakes::class,
            SiteLakes::class => PostgresSiteLakes::class,
            Shares::class => PostgresShares::class,
            SitePages::class => PostgresSitePages::class,
            PublicPages::class => PostgresPublicPages::class,
            Previews::class => PostgresPreviews::class,
            Renewals::class => PostgresRenewals::class,
        ]);
        $source = InventedSite::source(1);
        $container = $this->kernel->container();
        $container->get(InMemoryActivities::class)->activities = array_slice($source->activities, 0, 1);
        $container->get(InMemoryPhotos::class)->photos = array_map(static fn (Photo $photo): Photo => new Photo(
            $photo->id,
            // far enough apart to be suggested both
            new DateTimeImmutable($photo->isVideo ? '2026-05-01T09:00:00Z' : '2026-05-01T08:00:00Z'),
            false,
            $photo->position,
            $photo->width,
            $photo->height,
            $photo->largeFile,
            $photo->thumbnail,
            $photo->clipFile,
        ), $source->photos);
        $container->get(InMemoryClips::class)->clips = ['secret-clip-0-1' => 'moving'];
        $container->get(InMemoryFiles::class)->files = [
            'secret-file-0-0' => 'large',
            'trail.gpx' => InventedTrail::gpx([['1', 'Gate, Mill', 10.0], ['2', 'Mill, Lake', 10.0]]),
            'other.gpx' => InventedTrail::gpx([['1', 'Gate, Lake', 20.0]]),
        ];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    public function testATrip(): void
    {
        $id = $this->admin('createTrip(input: { name: "Silver Coast", from: "2026-05-01", to: "2026-05-02",'
            . ' timeZone: "Europe/London" }) { trip { id } }')->in('trip')->text('id');
        self::assertSame(404, $this->get('/pictures/none/small')->getStatusCode());

        $this->ask('/graphql/admin', "{ trip(id: \"$id\") { days { photos { id } } } }");
        $put = $this->admin("showOnSite(input: { id: \"$id\", photos: [\"secret-photo-0-0\", \"secret-photo-0-1\"] })"
            . ' { site { url } userErrors { code } }');
        self::assertSame('https://example.org/adventures/silver-coast-2026', $put->in('site')->text('url'));
        [$one, $other] = $this->photos();
        $small = $this->get("/pictures/$one/small");
        self::assertSame(['small 0 0', 'public, max-age=300'], [
            (string) $small->getBody(),
            $small->getHeaderLine('cache-control'),
        ]);
        self::assertSame('large', (string) $this->get("/pictures/$one/large")->getBody());
        self::assertSame(404, $this->get("/pictures/$other/large")->getStatusCode(), 'its file is gone');
        self::assertSame(200, $this->get("/pictures/$other/small")->getStatusCode());
        self::assertSame('moving', (string) $this->get("/pictures/$other/clip")->getBody());
        $part = $this->kernel->handle(Requests::get("/pictures/$other/clip")->withHeader('range', 'bytes=2-'));
        self::assertSame([206, 'ving'], [$part->getStatusCode(), (string) $part->getBody()]);
        self::assertSame(404, $this->get("/pictures/$one/clip")->getStatusCode(), 'it is no video');
        self::assertStringContainsString("trips_on_site 1\n", (string) $this->get('/metrics')->getBody());

        $this->admin("changeTrip(input: { id: \"$id\", coverPhotoId: \"secret-photo-0-0\" }) { userErrors { code } }");
        self::assertNull($this->mainPhoto(), 'the cover is not the main photo of its day');
        $main = $this->admin("chooseMainPhoto(input: { tripId: \"$id\", day: \"2026-05-01\","
            . ' photoId: "secret-photo-0-1" }) { trip { days { mainPhotoId } } userErrors { code } }');
        self::assertSame('secret-photo-0-1', $main->in('trip')->list('days')[0]->text('mainPhotoId'));
        self::assertSame($other, $this->mainPhoto());
        self::assertFalse($this->hasPreview());
        // a round for the copy, one for the preview
        foreach ([1, 2] as $round) {
            $console = Console::standalone($this->kernel, 'trips', 'test');
            self::assertSame(0, CommandLines::run($console, ['shares:renew', '--once'])->code, "round $round");
        }
        self::assertTrue($this->hasPreview());
        $preview = $this->get("/pictures/$one/preview");
        self::assertSame(['preview of large', 'image/jpeg'], [
            (string) $preview->getBody(),
            $preview->getHeaderLine('content-type'),
        ]);
        self::assertSame(404, $this->get("/pictures/$other/preview")->getStatusCode(), 'it is no cover');

        $this->kernel->container()->get(InMemoryPhotos::class)->isReachable = false;
        $this->admin("chooseTripPhotos(input: { tripId: \"$id\", day: \"2026-05-01\","
            . ' photoIds: ["secret-photo-0-1"] }) { userErrors { code } }');
        self::assertSame([$other], $this->photos());
        self::assertSame(404, $this->get("/pictures/$one/small")->getStatusCode());
        self::assertSame(404, $this->get("/pictures/$one/preview")->getStatusCode());
        self::assertFalse($this->hasPreview());
        $this->admin("changeTrip(input: { id: \"$id\", text: \"Sun and wind\" }) { userErrors { code } }");
        self::assertSame(200, $this->get("/pictures/$other/clip")->getStatusCode(), 'it is still on the page');
        $text = 'publicTrip(slug: "silver-coast-2026") { text }';
        self::assertTrue($this->visit($text)->in('publicTrip')->has('text'));
        self::assertTrue($this->admin("showOnSite(input: { id: \"$id\", withNotes: false })"
            . ' { isPending userErrors { code } }')->isTrue('isPending'));
        self::assertFalse($this->visit($text)->in('publicTrip')->has('text'));
        self::assertSame([$other], $this->photos());

        $this->admin("takeOffSite(id: \"$id\") { userErrors { code } }");
        self::assertFalse($this->visit('publicTrip(slug: "silver-coast-2026") { name }')->has('publicTrip'));
        self::assertSame(404, $this->get("/pictures/$other/small")->getStatusCode());
        self::assertSame(404, $this->get("/pictures/$other/clip")->getStatusCode());
        self::assertStringContainsString("trips_on_site 0\n", (string) $this->get('/metrics')->getBody());
    }

    public function testATrail(): void
    {
        $id = $this->admin('createTrail(input: { name: "Silver Way", kind: ON_FOOT, timeZone: "Europe/London",'
            . ' fileId: "trail.gpx" }) { trail { id } }')->in('trail')->text('id');
        $this->admin("answerTrailActivity(input: { trailId: \"$id\", activityId: \"secret-activity-0\","
            . ' isPart: true }) { userErrors { code } }');

        $this->admin("showOnSite(input: { id: \"$id\", slug: \"the-way\", source: { name: \"Lantern Club\","
            . ' url: "https://lanterns.example.org/" } }) { userErrors { code } }');
        self::assertSame('Lantern Club', $this->visit('publicTrail(slug: "the-way") { source { name url } }')
            ->in('publicTrail')->in('source')->text('name'));
        self::assertSame(['ONGOING', 2.0], $this->trail());

        $this->kernel->container()->get(InMemoryActivities::class)->isReachable = false;
        $this->admin("drawTrail(input: { trailId: \"$id\", fileId: \"other.gpx\" }) { userErrors { code } }");
        self::assertSame(['ONGOING', 1.0], $this->trail());
        $this->admin("answerTrailActivity(input: { trailId: \"$id\", activityId: \"secret-activity-0\","
            . ' isPart: false }) { userErrors { code } }');
        self::assertSame(['PLANNED', 1.0], $this->trail());

        $this->admin("removeTrail(id: \"$id\") { removedId }");
        self::assertSame([], $this->visit('publicAdventures { slug }')->list('publicAdventures'));
    }

    /** What the owner says about laps is said here through the store: it comes in over HTTP with its own test. */
    public function testALake(): void
    {
        $container = $this->kernel->container();
        $source = InventedSite::lakeSource();
        $rides = $container->get(InMemoryActivities::class);
        $rides->activities = $source->activities;
        $container->get(InMemoryPhotos::class)->photos = $source->photos;
        $lake = InventedSite::lake();
        $id = $lake->id->asString();
        $container->get(Lakes::class)->add($lake);

        $put = $this->admin("showOnSite(input: { id: \"$id\" }) { site { url } userErrors { code } }");
        self::assertSame('https://example.org/adventures/around-mirror-lake', $put->in('site')->text('url'));
        self::assertSame(['Fog', 'Walk 1'], $this->laps());
        self::assertFalse($this->visit('publicLakes { title }')->has('publicLakes'));
        $list = new LakeListToSave('Lakes of Northland', null, true);
        self::assertInstanceOf(SiteLakeList::class, $container->get(Pipelines::class)->run(SaveLakeList::class, $list));
        self::assertFalse($this->visit('publicLakes { title }')->has('publicLakes'), 'its worker makes it');
        $this->renew();
        self::assertSame([['around-mirror-lake', 2]], $this->lakes());

        // from here on the other services are out of reach: what is taken away is gone all the same
        $rides->isReachable = false;
        $container->get(InMemoryPhotos::class)->isReachable = false;
        $follow = $container->get(SiteCopies::class);
        $container->get(Lakes::class)->change($lake->id, static function (Lake $lake) use ($follow): Lake {
            foreach ($lake->laps as $lap) {
                // that of Walk 1
                if ($lap->activities[0]->asString() === 'secret-activity-1') {
                    $lake = $lake->withLap($lap->said(false));
                }
            }
            $follow->follow($lake);

            return $lake;
        });
        self::assertSame(['Fog'], $this->laps());
        self::assertSame([['around-mirror-lake', 1]], $this->lakes());

        $this->admin("takeOffSite(id: \"$id\") { userErrors { code } }");
        self::assertFalse($this->visit('publicLakePage(slug: "around-mirror-lake") { name }')->has('publicLakePage'));
        self::assertSame([], $this->visit('publicLakePages { name }')->list('publicLakePages'));
        self::assertSame([[null, 1]], $this->lakes(), 'the lake is still in the list');

        $container->get(Lakes::class)->remove($lake->id);
        $follow->followRemoval();
        self::assertFalse($this->visit('publicLakes { title }')->has('publicLakes'));
    }

    /** @return list<string> the names of the laps on the page of the lake */
    private function laps(): array
    {
        $page = $this->visit('publicLakePage(slug: "around-mirror-lake") { laps { name } }')->in('publicLakePage');

        return array_map(static fn (Json $lap): string => $lap->text('name'), $page->list('laps'));
    }

    /** @return list<array{?string, int}> the page of each lake of the list, and how many laps it has */
    private function lakes(): array
    {
        $list = $this->visit('publicLakes { lakes { pageSlug sums { count } } }')->in('publicLakes');

        return array_map(static fn (Json $lake): array => [
            $lake->has('pageSlug') ? $lake->text('pageSlug') : null,
            (int) $lake->in('sums')->number('count'),
        ], $list->list('lakes'));
    }

    private function renew(): void
    {
        $console = Console::standalone($this->kernel, 'trips', 'test');
        // a round for the copy, one for the list
        foreach ([1, 2] as $round) {
            self::assertSame(0, CommandLines::run($console, ['shares:renew', '--once'])->code, "round $round");
        }
    }

    /** @return list<string> the names of those of the first day */
    private function photos(): array
    {
        $trip = $this->visit('publicTrip(slug: "silver-coast-2026") { days { photos { id picture { small } } } }');

        return array_map(
            static fn (Json $photo): string => $photo->text('id'),
            $trip->in('publicTrip')->list('days')[0]->list('photos'),
        );
    }

    /** Of the first day. */
    private function mainPhoto(): ?string
    {
        $day = $this->visit('publicTrip(slug: "silver-coast-2026") { days { mainPhotoId } }')
            ->in('publicTrip')->list('days')[0];

        return $day->has('mainPhotoId') ? $day->text('mainPhotoId') : null;
    }

    private function hasPreview(): bool
    {
        return $this->visit('publicTrip(slug: "silver-coast-2026") { preview }')->in('publicTrip')->has('preview');
    }

    /** @return array{string, float} its state and how many stages it has */
    private function trail(): array
    {
        $trail = $this->visit('publicTrail(slug: "the-way") { state stages { number } }')->in('publicTrail');

        return [$trail->text('state'), (float) count($trail->list('stages'))];
    }

    private function admin(string $mutation): Json
    {
        $data = $this->ask('/graphql/admin', "mutation { $mutation }");
        $name = explode('(', $mutation)[0];
        $answer = $data->in($name);
        self::assertSame([], $answer->has('userErrors') ? $answer->list('userErrors') : []);

        return $answer;
    }

    private function visit(string $query): Json
    {
        return $this->ask('/graphql/public', "{ $query }");
    }

    private function ask(string $path, string $query): Json
    {
        $answer = Json::object(Responses::json($this->kernel->handle(Requests::json($path, ['query' => $query]))));
        self::assertFalse($answer->has('errors'));

        return $answer->in('data');
    }

    private function get(string $path): ResponseInterface
    {
        return $this->kernel->handle(Requests::get($path));
    }
}
