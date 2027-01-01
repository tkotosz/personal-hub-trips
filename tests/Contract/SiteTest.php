<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activity;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Cover;
use App\Domain\Day;
use App\Domain\DrawnStage;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Name;
use App\Domain\OnWay;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Previews;
use App\Domain\PublicCopy;
use App\Domain\PublicLakeList;
use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\Renewals;
use App\Domain\Share;
use App\Domain\SharedPage;
use App\Domain\Shares;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Sky;
use App\Domain\Slug;
use App\Domain\SummitReached;
use App\Domain\TimeZone;
use App\Domain\TownReached;
use App\Domain\Trail;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\Trails;
use App\Domain\TrailSource;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Weather;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryLakes;
use App\Infrastructure\InMemory\InMemoryRenewals;
use App\Infrastructure\InMemory\InMemoryShares;
use App\Infrastructure\InMemory\InMemorySite;
use App\Infrastructure\InMemory\InMemorySiteLakes;
use App\Infrastructure\InMemory\InMemoryTrails;
use App\Infrastructure\InMemory\InMemoryTrips;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresLakes;
use App\Infrastructure\Postgres\PostgresPreviews;
use App\Infrastructure\Postgres\PostgresPublicPages;
use App\Infrastructure\Postgres\PostgresRenewals;
use App\Infrastructure\Postgres\PostgresShares;
use App\Infrastructure\Postgres\PostgresSiteLakes;
use App\Infrastructure\Postgres\PostgresSitePages;
use App\Infrastructure\Postgres\PostgresTrails;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Tests\Support\InventedLake;
use App\Tests\Support\PostgresSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/** The same cases for the owner's site, in memory and in PostgreSQL, with the trips and trails that are on it. */
final class SiteTest extends TestCase
{
    private const string NOON = '2026-12-10T12:00:00Z';

    private static ?PostgresSchema $schema = null;
    private SitePages $pages;
    private PublicPages $public;
    private Previews $previews;
    private Renewals $renewals;
    private Shares $shares;
    private Trips $trips;
    private Trails $trails;
    private Lakes $lakes;
    private SiteLakes $list;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{bool}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [false];
        yield 'PostgreSQL' => [true];
    }

    #[DataProvider('stores')]
    public function testKeptAndTakenOff(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$trip, $trail] = [$this->trip(), $this->trail()];
        self::assertNull($this->pages->of($trip));
        self::assertNull($this->pages->slugOf($trip));

        $page = $this->keep($trip, 'silver-coast', withNotes: false);
        $this->keep($trail, 'silver-way');

        self::assertEquals(
            new SitePage(
                $trip,
                Slug::fromTrusted('silver-coast'),
                false,
                new DateTimeImmutable(self::NOON),
                $page->key,
                null,
                $page->state,
            ),
            $page,
        );
        self::assertEquals($trail, $this->pages->of($trail)?->adventure);
        self::assertEqualsCanonicalizing([$trip->asString(), $trail->asString()], array_keys($this->pages->all()));

        $this->pages->takeOff($trip);

        self::assertNull($this->pages->of($trip));
        self::assertSame([$trail->asString()], array_keys($this->pages->all()));
        self::assertSame('silver-coast', $this->pages->slugOf($trip)?->asString(), 'its address is kept for it');
        $this->pages->takeOff($trip);
        self::assertNull($this->pages->of($trip));
    }

    #[DataProvider('stores')]
    public function testWhoMadeATrailIsKeptWithItsPage(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$trip, $trail] = [$this->trip(), $this->trail()];
        self::assertNull($this->pages->sourceOf($trail));

        $this->keep($trip, 'silver-coast');
        $club = $this->keep($trail, 'silver-way')->source;
        self::assertEquals(self::club(), $club);
        self::assertEquals(self::club(), $this->pages->sourceOf($trail));
        self::assertNull($this->pages->sourceOf($trip));

        $friends = TrailSource::fromTrusted('Friends of the Way', 'https://friends.example.org/út');
        $this->keep($trail, 'silver-way', source: $friends);
        $this->publish($this->page($trail), self::copy('Way', '1'));
        self::assertEquals($friends, $this->page($trail)->source);

        $this->pages->takeOff($trail);
        self::assertEquals($friends, $this->pages->sourceOf($trail), 'also while it is off the site');
        $this->trails->remove($trail->id);
        self::assertNull($this->pages->sourceOf($trail));
    }

    public function testNoTrailIsOnTheSiteWithoutTheOneWhoMadeIt(): void
    {
        $this->open(true);
        $trail = $this->trail();
        $page = self::sitePage($trail, 'silver-way', $this->pages->nextKey());

        try {
            $this->pages->keep(
                new SitePage($trail, $page->slug, true, $page->publishedAt, $page->key, null),
                static fn (): ?PublicCopy => null,
            );
            self::fail('It was kept');
        } catch (RuntimeException $why) {
            self::assertStringContainsString('violates check constraint', $why->getMessage());
        }
        self::assertNull($this->pages->of($trail));
    }

    #[DataProvider('stores')]
    public function testVisitorsReadTheCopy(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$trip, $trail] = [$this->trip(), $this->trail()];
        $page = $this->keep($trip, 'silver-coast');
        self::assertSame([], $this->public->cards(), 'nothing before the first copy');
        self::assertNull($this->content('silver-coast'));

        $pictures = ['n1' => self::photo('p1'), 'n2' => self::photo('p2')];
        $this->publish($page, self::copy('Árvíztűrő', '1 2026-05-02', $pictures));
        $this->publish($this->keep($trail, 'silver-way'), self::copy('Way', '2 2026-05-01'));

        self::assertSame(['silver-way', 'silver-coast'], array_map(
            static fn (PublicPage $card): string => $card->slug->asString(),
            $this->public->cards(),
        ));
        self::assertJsonStringEqualsJsonString('{"card": "Árvíztűrő"}', $this->public->cards()[1]->json);
        self::assertSame('{"card":"Way"}', $this->public->cardAt(Slug::fromTrusted('silver-way'))?->json);
        self::assertJsonStringEqualsJsonString('{"content": "Árvíztűrő"}', $this->content('silver-coast') ?? '');
        self::assertNull($this->content('silver-coast', AdventureKind::Trail), 'it is no trail');
        self::assertSame('{"content":"Way"}', $this->content('silver-way', AdventureKind::Trail));
        self::assertNull($this->content('golden-coast'));
        self::assertSame('small p1', $this->public->picture('n1')?->smallBytes());
        self::assertSame('large p1', $this->public->picture('n1')->file);
        self::assertSame('clip p1', $this->public->picture('n1')?->clip);
        self::assertNull($this->public->picture('n3'));

        $this->pages->takeOff($trip);

        self::assertCount(1, $this->public->cards());
        self::assertNull($this->content('silver-coast'));
        self::assertNull($this->public->cardAt(Slug::fromTrusted('silver-coast')));
        self::assertNull($this->public->picture('n1'));
        self::assertNull($this->public->picture('n2'));
    }

    #[DataProvider('stores')]
    public function testThePageOfALakeIsNoTripAndNoTrail(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $lake = InventedLake::with();
        $this->lakes->add($lake);
        $id = AdventureId::of($lake);
        $old = $this->keep($id, 'around-mirror-lake');

        self::assertEquals($id, $old->adventure);
        $now = new DateTimeImmutable(self::NOON);
        self::assertEquals($id, $this->renewals->next($now, $now, $now));

        $this->lakes->change($lake->id, static fn (Lake $lake): Lake => $lake);
        $this->publish($old, self::copy('old', '1'));
        self::assertNull($this->content('around-mirror-lake', AdventureKind::Lake), 'it changed in the meantime');

        $this->publish($this->page($id), self::copy('Around', '1'));
        self::assertSame('{"content":"Around"}', $this->content('around-mirror-lake', AdventureKind::Lake));
        self::assertNull($this->content('around-mirror-lake', AdventureKind::Trip));
        self::assertNull($this->content('around-mirror-lake', AdventureKind::Trail));

        $this->lakes->remove($lake->id);

        self::assertNull($this->pages->of($id));
        self::assertNull($this->content('around-mirror-lake', AdventureKind::Lake));
        self::assertFalse($this->pages->isFree(Slug::fromTrusted('around-mirror-lake'), $this->trip()));
    }

    #[DataProvider('stores')]
    public function testALakeIsInNoListOfAdventures(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $this->publish($this->keep($this->trip(), 'silver-coast'), self::copy('Coast', '1'));
        $before = $this->public->cards();
        $lake = $this->lake();
        $page = $this->keep($lake, 'around-mirror-lake');

        $this->publish($page, self::lakeCopy('Around'));
        self::assertEquals($before, $this->public->cards(), 'with its first copy');
        $this->lakes->change($lake->id, function (Lake $lake): Lake {
            $this->pages->rebuild(AdventureId::of($lake), static fn (): PublicCopy => self::lakeCopy('Anew'));

            return $lake;
        });
        self::assertEquals($before, $this->public->cards(), 'with one that was made anew');

        $address = $this->public->cardAt(Slug::fromTrusted('around-mirror-lake'));
        self::assertSame('{"kind":"LAKE","name":"Anew"}', $address?->json, 'its content stands in for its card');
        self::assertSame('{"card":"Coast"}', $this->public->cardAt(Slug::fromTrusted('silver-coast'))?->json);
        if (self::$schema !== null) {
            self::assertCount(1, new Database(self::$schema->pdo)->rows(
                'SELECT slug FROM site_pages WHERE card IS NULL AND position IS NULL AND content IS NOT NULL',
            ), 'never the text null');
        }

        $this->publish($this->page($lake), null);
        self::assertNull($this->public->cardAt(Slug::fromTrusted('around-mirror-lake')), 'there is nothing to show');
    }

    #[DataProvider('stores')]
    public function testThePagesOfLakesAreThoseSomebodyCanOpen(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $this->publish($this->keep($this->trip(), 'silver-coast'), self::copy('Coast', '1'));
        $lakes = [];
        foreach (['around-owl-lake', 'around-mirror-lake', 'around-lantern-lake'] as $slug) {
            $lakes[$slug] = $this->lake();
            $this->keep($lakes[$slug], $slug);
        }
        self::assertNull($this->public->lakes(), 'the list is off');
        $this->list->save(
            new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), true),
            static fn (): ?array => null,
        );
        self::assertNull($this->public->lakes(), 'it was not copied yet');
        $this->list->publish(
            self::source(),
            static fn (): array => ['title' => 'Lakes'],
            new DateTimeImmutable(self::NOON),
        );
        self::assertSame([[], []], [$this->public->lakePages(), $this->listSeen()->pages], 'no copy yet');

        $pictures = ['n1' => self::photo('p1')];
        $this->publish($this->page($lakes['around-owl-lake']), self::lakeCopy('Owl', $pictures, 'n1'));
        $this->publish($this->page($lakes['around-mirror-lake']), self::lakeCopy('Mirror'));
        $this->publish($this->page($lakes['around-lantern-lake']), null);
        $this->previews->put(new Cover('n1', 'large p1'), 'jpeg');

        self::assertEquals([
            new PublicPage(Slug::fromTrusted('around-mirror-lake'), '{"kind":"LAKE","name":"Mirror"}'),
            new PublicPage(Slug::fromTrusted('around-owl-lake'), '{"kind":"LAKE","name":"Owl"}', 'n1'),
        ], $this->public->lakePages());
        self::assertEqualsCanonicalizing([
            $lakes['around-owl-lake']->asString() => Slug::fromTrusted('around-owl-lake'),
            $lakes['around-mirror-lake']->asString() => Slug::fromTrusted('around-mirror-lake'),
        ], $this->listSeen()->pages);
        self::assertSame('{"title":"Lakes"}', $this->listSeen()->json);

        $this->pages->takeOff($lakes['around-owl-lake']);
        self::assertSame([$lakes['around-mirror-lake']->asString()], array_keys($this->listSeen()->pages));
        self::assertCount(1, $this->public->lakePages());
    }

    #[DataProvider('stores')]
    public function testANewCopyTakesThePlaceOfTheOldOne(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $this->publish($this->keep($trip, 'silver-coast'), self::copy('old', '1', [
            'n1' => self::photo('p1'),
            'n2' => self::photo('p2', isFull: false),
        ]));

        $this->publish($this->page($trip), self::copy('new', '1', [
            'n2' => self::photo('p2'),
            'n3' => self::photo('p3'),
        ]));

        self::assertSame('{"content":"new"}', $this->content('silver-coast'));
        self::assertNull($this->public->picture('n1'));
        self::assertSame('large p2', $this->public->picture('n2')?->file, 'it was made in the meantime');
        self::assertSame('clip p2', $this->public->picture('n2')->clip, 'this too');
        self::assertNotNull($this->public->picture('n3'));

        $this->publish($this->page($trip), null);

        self::assertNull($this->content('silver-coast'), 'there is nothing to show');
        self::assertSame([], $this->public->cards());
        self::assertNull($this->public->picture('n2'));
        self::assertNotNull($this->pages->of($trip), 'it stays on, for when there is');
    }

    #[DataProvider('stores')]
    public function testACopyOfAnOlderStateIsRefused(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $page = $this->keep($trip, 'silver-coast');
        $this->publish($page, self::copy('first', '1'));
        $old = $this->page($trip);

        // the owner changed it while a copy was made: that one may hold what they took away
        $this->tell($trip, 'Rain');
        $this->publish($old, self::copy('old', '1'));
        self::assertSame('{"content":"first"}', $this->content('silver-coast'));

        // how it is shown changed
        $old = $this->page($trip);
        $this->keep($trip, 'silver-coast', withNotes: false);
        $this->publish($old, self::copy('old', '1'));
        self::assertSame('{"content":"kept"}', $this->content('silver-coast'));

        // it was taken off, and put on again
        $old = $this->page($trip);
        $this->pages->takeOff($trip);
        $this->publish($old, self::copy('old', '1', ['n1' => self::photo('p1')]));
        self::assertNull($this->content('silver-coast'));
        $this->keep($trip, 'silver-coast');
        $this->publish($old, self::copy('old', '1', ['n1' => self::photo('p1')]));
        self::assertNull($this->content('silver-coast'));
        self::assertNull($this->public->picture('n1'));
    }

    #[DataProvider('stores')]
    public function testATrailWithAnotherLineIsInAnotherState(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trail = $this->trail();
        $old = $this->keep($trail, 'silver-way');

        $this->trails->draw($trail->id, self::line());
        $this->publish($old, self::copy('old', '1'));
        self::assertNull($this->content('silver-way', AdventureKind::Trail));

        $old = $this->page($trail);
        $this->trails->change($trail->id, static fn (Trail $trail): Trail => $trail->told(Words::fromTrusted('Sun')));
        $this->publish($old, self::copy('old', '1'));
        self::assertNull($this->content('silver-way', AdventureKind::Trail));
    }

    #[DataProvider('stores')]
    public function testTheCopyIsMadeAnewWithinAChange(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $page = $this->keep($trip, 'silver-coast');
        $source = self::source();
        $pictures = [];
        foreach ($source->photos as $photo) {
            $pictures[$page->pictureOf($photo->id)] = $photo;
        }
        [$stays, $goes] = array_keys($pictures);

        self::assertNull($this->rebuild($trip, self::copy('too early', '1')), 'there is no copy to be made anew');
        self::assertNull($this->content('silver-coast'));

        $first = self::copy('first', '1', $pictures);
        $this->pages->publish($this->page($trip), null, $source, $first, new DateTimeImmutable(self::NOON));
        $asked = $this->rebuild($trip, self::copy('without a photo', '1', [$stays => $pictures[$stays]]));

        self::assertNotNull($asked, 'what the services said is known');
        self::assertEquals($source->activities, $asked->activities);
        self::assertSame($source->heights, $asked->heights);
        self::assertEquals($source->placedBy, $asked->placedBy);
        self::assertEquals($source->onWay, $asked->onWay);
        self::assertEquals(self::withoutThumbnails($source->photos), self::withoutThumbnails($asked->photos));
        self::assertSame('{"content":"without a photo"}', $this->content('silver-coast'));
        self::assertNotNull($this->public->picture($stays));
        self::assertNull($this->public->picture($goes));

        $asked = $this->rebuild($trip, self::copy('still', '1', [$stays => $pictures[$stays]]));
        self::assertSame(['p1'], array_keys($asked->photos ?? []), 'one that was taken away has no picture any more');

        $this->rebuild($trip, null);
        self::assertNull($this->content('silver-coast'));
        self::assertNull($this->public->picture($stays));
    }

    #[DataProvider('stores')]
    public function testTheCopyIsMadeAnewWithHowItIsShown(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $first = $this->keep($trip, 'silver-coast');
        self::assertNull($this->content('silver-coast'), 'there is no copy to be made anew');
        $name = $first->pictureOf(HubId::fromTrusted('p1'));
        $this->renew($first);
        $this->publish($this->page($trip), self::copy('first', '1', [$name => self::photo('p1')]));
        $asked = [];
        $make = function (SitePage $page, SiteSource $source) use (&$asked, $trip): PublicCopy {
            $asked[] = [$page->withNotes, array_keys($source->photos), $this->trips->of($trip->id)?->id->asString()];

            return self::copy('without notes', '1');
        };

        self::assertTrue($this->pages->keep(self::sitePage($trip, 'golden-coast', $first->key, false), $make));

        self::assertSame([[false, ['p1'], $trip->asString()]], $asked);
        self::assertSame('{"content":"without notes"}', $this->content('golden-coast'));
        self::assertNull($this->public->picture($name));
        $noon = new DateTimeImmutable(self::NOON);
        $next = $this->renewals->next($noon->modify('-1 hour'), $noon->modify('-1 hour'), $noon);
        self::assertEquals($trip, $next, 'the services are asked soon');

        // all of it or nothing
        if ($isPostgres) {
            try {
                $this->pages->keep(
                    self::sitePage($trip, 'golden-coast', $first->key),
                    static fn (): never => throw new RuntimeException('No copy'),
                );
                self::fail('It was kept');
            } catch (RuntimeException $why) {
                self::assertSame('No copy', $why->getMessage());
            }
            self::assertFalse($this->page($trip)->withNotes);
        }
    }

    #[DataProvider('stores')]
    public function testASlugIsNeverGivenToAnother(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$one, $other] = [$this->trip(), $this->trail()];
        $this->publish($this->keep($one, 'silver-coast'), self::copy('one', '1'));
        $this->publish($this->keep($one, 'golden-coast'), self::copy('one', '1'));

        self::assertSame('golden-coast', $this->leadsTo('silver-coast'));
        foreach (['silver-coast', 'golden-coast'] as $slug) {
            self::assertTrue($this->pages->isFree(Slug::fromTrusted($slug), $one));
            self::assertFalse($this->pages->isFree(Slug::fromTrusted($slug), $other));
        }
        self::assertFalse($this->pages->keep(
            self::sitePage($other, 'silver-coast', $this->pages->nextKey()),
            static fn (): PublicCopy => self::copy('other', '1'),
        ));
        self::assertNull($this->pages->of($other), 'nothing changed');

        $this->publish($this->keep($one, 'silver-coast'), self::copy('one', '1'));
        self::assertSame('silver-coast', $this->leadsTo('golden-coast'));

        $this->trips->remove($one->id);
        self::assertSame([], $this->public->cards());
        self::assertNull($this->content('silver-coast'));
        self::assertFalse(
            $this->pages->isFree(Slug::fromTrusted('silver-coast'), $other),
            'someone may still have its address',
        );
    }

    #[DataProvider('stores')]
    public function testWhatIsRemovedIsGoneWithItsPictures(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$trip, $trail] = [$this->trip(), $this->trail()];
        $this->publish($this->keep($trip, 'silver-coast'), self::copy('trip', '1', ['n1' => self::photo('p1')]));
        $this->publish($this->keep($trail, 'silver-way'), self::copy('trail', '1', ['n2' => self::photo('p2')]));

        $this->trips->remove($trip->id);
        $this->trails->remove($trail->id);

        self::assertSame([], $this->public->cards());
        self::assertNull($this->public->picture('n1'));
        self::assertNull($this->public->picture('n2'));
        self::assertSame([], $this->pages->all());
    }

    #[DataProvider('stores')]
    public function testWhatIsToBeRenewed(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $noon = new DateTimeImmutable(self::NOON);
        $next = fn (int $hours): string => $this->renewals->next(
            $noon->modify(($hours - 1) . ' hours'),
            $noon->modify(($hours - 1) . ' hours'),
            $noon->modify("$hours hours"),
        )?->asString() ?? '';
        self::assertSame('', $next(0));
        [$shared, $onSite, $trail] = [$this->trip(), $this->trip(), $this->trail()];
        $this->shares->keep(new Share($shared->id, $this->shares->nextAddress(), true, true, $noon));
        $this->renewShare($shared);
        $this->renew($this->keep($onSite, 'silver-coast'));
        self::assertSame('', $next(1), 'an hour old is not older than an hour');

        $this->tell($onSite, 'Sun');
        self::assertSame($onSite->asString(), $next(1), 'the trip changed');
        $this->keep($trail, 'silver-way');
        self::assertSame($trail->asString(), $next(1), 'one never tried goes before one tried again');
        $again = $this->renewals->next($noon, $noon, $noon->modify('2 hours'));
        self::assertEquals($onSite, $again, 'trips and trails are told apart');
        self::assertSame($shared->asString(), $next(3), 'the shares are in the same queue');
        self::assertSame($trail->asString(), $next(4), 'one that could not be renewed holds up no other');

        $this->renew($this->page($onSite));
        $this->renew($this->page($trail));
        self::assertSame('', $next(1));
        self::assertNotSame('', $next(2), 'more than an hour old');

        $this->pages->publish($this->page($trail), null, self::source(), self::copy('new', '1'), $noon);
        self::assertSame($trail->asString(), $next(1), 'its services were asked before it was changed');
        $this->pages->takeOff($trail);
        self::assertSame('', $next(1));
    }

    #[DataProvider('stores')]
    public function testAPageWithoutAllItsLargePicturesIsRenewedSooner(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $noon = new DateTimeImmutable(self::NOON);
        $next = fn (int $minutes): ?AdventureId => $this->renewals->next(
            $noon->modify(($minutes - 60) . ' minutes'),
            $noon->modify(($minutes - 2) . ' minutes'),
            $noon->modify("$minutes minutes"),
        );
        [$whole, $other] = [$this->trip(), $this->trip()];
        $this->publish($this->keep($whole, 'silver-coast'), self::copy('one', '1', ['n1' => self::photo('p1')]));
        $pictures = ['n2' => self::photo('p2'), 'n3' => self::photo('p3', false)];
        $this->publish($this->keep($other, 'golden-coast'), self::copy('other', '1', $pictures));

        self::assertNull($next(2));
        self::assertEquals($other, $next(3), 'a large picture is missing');

        $this->publish($this->page($other), self::copy('other', '1', ['n2' => self::photo('p2')]));
        self::assertNull($next(3), 'every large picture is there');
    }

    #[DataProvider('stores')]
    public function testOneThatIsSharedAndOnTheSiteIsTriedOnce(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $noon = new DateTimeImmutable(self::NOON);
        [$both, $other] = [$this->trip(), $this->trip()];
        $this->shares->keep(new Share($both->id, $this->shares->nextAddress(), true, true, $noon));
        $this->keep($both, 'silver-coast');
        $this->shares->keep(new Share($other->id, $this->shares->nextAddress(), true, true, $noon->modify('1 hour')));

        self::assertEquals($both, $this->renewals->next($noon, $noon, $noon));
        self::assertEquals($other, $this->renewals->next($noon, $noon, $noon->modify('1 minute')));
    }

    #[DataProvider('stores')]
    public function testACopyFollowsWhatIsSaidOfTheActivitiesAlone(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $lake = $this->lake();
        $page = $this->keep($lake, 'around-mirror-lake');
        $photo = self::photo('p1');
        $this->publish($page, self::lakeCopy('before', [$page->pictureOf($photo->id) => $photo]));
        $noon = new DateTimeImmutable(self::NOON);
        $offSite = [InventedLake::ride('r1', self::NOON, isOffSite: true)];
        $asked = [];
        $make = static function (SitePage $page, SiteSource $source) use (&$asked): PublicCopy {
            $asked[] = [$source->activities, array_keys($source->photos)];

            return self::lakeCopy('after');
        };

        $this->pages->rebuildWith($lake, $offSite, $make);

        self::assertSame('{"kind":"LAKE","name":"after"}', $this->content('around-mirror-lake', AdventureKind::Lake));
        self::assertNull($this->renewals->next($noon->modify('-1 hour'), $noon->modify('-1 hour'), $noon));
        $later = $noon->modify('61 minutes');
        $next = $this->renewals->next($later->modify('-1 hour'), $later->modify('-1 hour'), $later);
        self::assertEquals($lake, $next, 'it still waits as long as it did');

        // a change of the owner's after that is made of the same
        $this->pages->rebuild($lake, $make);
        self::assertEquals([[$offSite, ['p1']], [$offSite, []]], $asked);

        $this->pages->takeOff($lake);
        $this->pages->rebuildWith($lake, $offSite, $make);
        self::assertCount(2, $asked, 'one that is off the site has none');
    }

    /** @return iterable<string, array{AdventureKind}> */
    public static function kinds(): iterable
    {
        foreach (AdventureKind::cases() as $kind) {
            yield $kind->value => [$kind];
        }
    }

    /** One it does not wait for would read it as it was before, and show what was just taken away. */
    #[DataProvider('kinds')]
    public function testOnePutOnTheSiteAgainWaitsForAChangeOfIt(AdventureKind $kind): void
    {
        $this->open(true);
        $adventure = match ($kind) {
            AdventureKind::Trip => $this->trip(),
            AdventureKind::Trail => $this->trail(),
            AdventureKind::Lake => $this->lake(),
        };
        $page = $this->keep($adventure, 'silver-coast');
        $this->pages->takeOff($adventure);
        $other = self::$schema?->another() ?? self::fail('There is no schema');
        $other->exec("SET lock_timeout = '100ms'");
        $second = new PostgresSitePages(new Database($other));
        $isShown = false;

        new Database(self::$schema->pdo)->atOnce(function () use ($adventure, $page, $second, &$isShown): void {
            $this->pages->rebuild($adventure, static fn (): PublicCopy => self::copy('changed', '1'));
            try {
                $isShown = $second->keep($page, static fn (): PublicCopy => self::copy('before', '1'));
            } catch (RuntimeException $exception) {
                $cause = $exception->getPrevious();
                self::assertSame('55P03', $cause?->getCode(), 'it gave up waiting for the lock');
            }
        });

        self::assertFalse($isShown);
        self::assertTrue($second->keep($page, static fn (): PublicCopy => self::copy('changed', '1')));
    }

    public function testVisitorsReadOnlyWhatWasMadeForThem(): void
    {
        $this->open(true);
        $this->publish($this->keep($this->trip(), 'silver-coast'), self::copy('one', '1', ['n1' => self::photo('p1')]));
        $this->publish($this->keep($this->lake(), 'around-mirror-lake'), self::lakeCopy('Around'));
        $this->list->save(
            new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), true),
            static fn (): ?array => null,
        );
        $this->list->publish(
            self::source(),
            static fn (): array => ['title' => 'Lakes'],
            new DateTimeImmutable(self::NOON),
        );

        // whatever else the service has could be gone
        self::$schema?->pdo->exec(
            'DROP TABLE trip_plan_days; DROP TABLE trip_plan_pictures; DROP TABLE trip_plans; DROP TABLE days_off;'
            . ' DROP TABLE site_sources; DROP TABLE trip_shares; DROP TABLE trips CASCADE; DROP TABLE trails CASCADE;'
            . ' DROP TABLE lake_laps; DROP TABLE lakes CASCADE',
        );

        self::assertSame([], $this->public->plans(new DateTimeImmutable('2026-01-01T00:00:00Z')));
        self::assertCount(1, $this->public->cards());
        self::assertSame('{"content":"one"}', $this->content('silver-coast'));
        self::assertNotNull($this->public->cardAt(Slug::fromTrusted('silver-coast')));
        self::assertNotNull($this->public->picture('n1'));
        self::assertNull($this->public->preview('n1'));
        self::assertSame('{"kind":"LAKE","name":"Around"}', $this->content('around-mirror-lake', AdventureKind::Lake));
        self::assertCount(1, $this->public->lakePages());
        self::assertSame('{"title":"Lakes"}', $this->public->lakes()?->json);
        self::assertCount(1, $this->public->lakes()->pages);
    }

    #[DataProvider('stores')]
    public function testACoverGetsItsPreview(bool $isPostgres): void
    {
        $this->open($isPostgres);
        [$trip, $trail] = [$this->trip(), $this->trail()];
        $pictures = ['n1' => self::photo('p1'), 'n2' => self::photo('p2', isFull: false)];
        $this->publish($this->keep($trip, 'silver-coast'), self::copy('trip', '1', $pictures, 'n1'));
        $this->publish($this->keep($trail, 'silver-way'), self::copy('trail', '1', ['n3' => self::photo('p3')], 'n3'));

        $covers = [$this->nextCover(0), $this->nextCover(0)];
        self::assertEqualsCanonicalizing([new Cover('n1', 'large p1'), new Cover('n3', 'large p3')], $covers);
        self::assertNull($this->nextCover(0), 'both are being made');
        self::assertSame([null, null], [$this->preview('silver-coast'), $this->public->preview('n1')]);

        $this->previews->put(new Cover('n1', 'large p1'), "\xFF\xD8 jpeg");

        self::assertSame(['n1', "\xFF\xD8 jpeg"], [$this->preview('silver-coast'), $this->public->preview('n1')]);
        self::assertNull($this->preview('silver-way', AdventureKind::Trail), 'each has its own');
        self::assertNull($this->nextCover(9));
        self::assertEquals(new Cover('n3', 'large p3'), $this->nextCover(10), 'it is tried again');
        self::assertNull($this->nextCover(10));

        $this->publish($this->page($trip), self::copy('new', '1', $pictures, 'n1'));
        self::assertSame('n1', $this->preview('silver-coast'), 'another copy with the same cover');
        $this->pages->takeOff($trip);
        self::assertNull($this->public->preview('n1'));
        $this->previews->put(new Cover('n1', 'large p1'), 'too late');
        self::assertNull($this->public->preview('n1'));
        $this->trails->remove($trail->id);
        self::assertNull($this->nextCover(60));
    }

    #[DataProvider('stores')]
    public function testAnotherCoverGetsAnotherPreview(bool $isPostgres): void
    {
        $this->open($isPostgres);
        $trip = $this->trip();
        $all = ['n1' => self::photo('p1'), 'n2' => self::photo('p2'), 'n3' => self::photo('p3', isFull: false)];
        $this->publish($this->keep($trip, 'silver-coast'), self::copy('one', '1', $all, 'n1'));
        $one = $this->nextCover(0);
        self::assertNotNull($one);
        $this->previews->put($one, 'one');

        $this->publish($this->page($trip), self::copy('other', '1', $all, 'n2'));
        self::assertNull($this->preview('silver-coast'));
        self::assertNull($this->public->preview('n1'), 'that photo is no cover any more');
        $this->previews->put($one, 'too late');
        self::assertNull($this->public->preview('n1'));
        $other = new Cover('n2', 'large p2');
        self::assertEquals($other, $this->nextCover(0));
        $this->previews->put($other, 'other');
        self::assertSame('n2', $this->preview('silver-coast'));

        // its picture is another one
        $this->publish($this->page($trip), self::copy('same', '1', [...$all, 'n2' => self::photo('p4')], 'n2'));
        self::assertNull($this->public->preview('n2'));
        $this->previews->put($other, 'of the old one');
        self::assertNull($this->public->preview('n2'));
        $again = new Cover('n2', 'large p4');
        self::assertEquals($again, $this->nextCover(0));
        $this->previews->put($again, 'again');

        // the owner takes that photo away
        $this->rebuild($trip, self::copy('without', '1', ['n1' => $all['n1']], 'n1'));
        self::assertNull($this->public->preview('n2'));
        self::assertNull($this->preview('silver-coast'));
        self::assertEquals(new Cover('n1', 'large p1'), $this->nextCover(0));

        // one without a large picture waits for it
        $this->publish($this->page($trip), self::copy('small', '1', $all, 'n3'));
        self::assertNull($this->nextCover(60));
        $this->publish($this->page($trip), null);
        self::assertNull($this->nextCover(60));
    }

    public function testNobodyCanGuessTheNamesOfPictures(): void
    {
        $this->open(false);
        $trip = $this->trip();
        [$one, $other] = [$this->pages->nextKey(), $this->pages->nextKey()];

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $one);
        self::assertNotSame($one, $other);
        $photo = HubId::fromTrusted('p1');
        $name = self::sitePage($trip, 'silver-coast', $one)->pictureOf($photo);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $name);
        self::assertSame($name, self::sitePage($trip, 'golden-coast', $one)->pictureOf($photo));
        self::assertNotSame($name, self::sitePage($trip, 'silver-coast', $other)->pictureOf($photo));
    }

    public function testWhatAReleaseFromBeforeTheLakesKeptIsStillRead(): void
    {
        $this->open(true);
        $trip = $this->trip();
        $this->publish($this->keep($trip, 'silver-coast'), self::copy('one', '1'));
        $changed = self::$schema?->pdo->exec(
            "UPDATE site_sources SET source = replace(source, '\"isOffSite\":false,', '')"
            . " WHERE source LIKE '%\"isOffSite\":false,%'",
        );
        self::assertSame(1, $changed);

        self::assertEquals(self::source()->activities, $this->rebuild($trip, self::copy('two', '1'))?->activities);
    }

    private function listSeen(): PublicLakeList
    {
        $list = $this->public->lakes();
        self::assertNotNull($list);

        return $list;
    }

    private function open(bool $isPostgres): void
    {
        if ($isPostgres) {
            self::$schema = PostgresSchema::create();
            $database = new Database(self::$schema->pdo);
            $this->pages = new PostgresSitePages($database);
            $this->public = new PostgresPublicPages($database);
            $this->previews = new PostgresPreviews($database);
            $this->renewals = new PostgresRenewals($database);
            $this->shares = new PostgresShares($database);
            $this->trips = new PostgresTrips($database);
            $this->trails = new PostgresTrails($database);
            $this->lakes = new PostgresLakes($database);
            $this->list = new PostgresSiteLakes($database);

            return;
        }
        $this->list = new InMemorySiteLakes();
        $site = new InMemorySite($this->list);
        $shares = new InMemoryShares();
        $this->pages = $this->public = $this->previews = $site;
        $this->renewals = new InMemoryRenewals($shares, $site);
        $this->shares = $shares;
        $this->trips = new InMemoryTrips($shares, $site);
        $this->trails = new InMemoryTrails($site);
        $this->lakes = new InMemoryLakes($site);
    }

    private function keep(
        AdventureId $adventure,
        string $slug,
        bool $withNotes = true,
        ?TrailSource $source = null,
    ): SitePage {
        $key = $this->pages->nextKey();
        self::assertTrue($this->pages->keep(
            self::sitePage($adventure, $slug, $key, $withNotes, $source),
            static fn (): PublicCopy => self::copy('kept', '1'),
        ));

        return $this->page($adventure);
    }

    private function page(AdventureId $adventure): SitePage
    {
        $page = $this->pages->of($adventure);
        self::assertNotNull($page);

        return $page;
    }

    private function publish(SitePage $page, ?PublicCopy $copy): void
    {
        $this->pages->publish($page, $page->state, self::source(), $copy, new DateTimeImmutable(self::NOON));
    }

    /** @return ?SiteSource what the new copy could be made of; null when none was made */
    private function rebuild(AdventureId $trip, ?PublicCopy $copy): ?SiteSource
    {
        $asked = [];
        $this->trips->change($trip->id, function (Trip $changed) use ($trip, $copy, &$asked): Trip {
            $make = static function (SitePage $page, SiteSource $source) use ($copy, &$asked): ?PublicCopy {
                $asked[] = $source;

                return $copy;
            };
            $this->pages->rebuild($trip, $make);

            return $changed;
        });

        return $asked[0] ?? null;
    }

    private function renew(SitePage $page): void
    {
        $this->publish($page, self::copy('new', '1'));
    }

    private function renewShare(AdventureId $trip): void
    {
        $share = $this->shares->of($trip->id);
        self::assertNotNull($share);
        $this->shares->publish($share, new SharedPage(['name' => 'new'], []), new DateTimeImmutable(self::NOON));
    }

    private function tell(AdventureId $trip, string $text): void
    {
        $this->trips->change($trip->id, static fn (Trip $trip): Trip => $trip->told(Words::fromTrusted($text)));
    }

    private function content(string $slug, AdventureKind $kind = AdventureKind::Trip): ?string
    {
        return $this->public->contentAt(Slug::fromTrusted($slug), $kind)?->json;
    }

    /** @return ?string the name of the preview of a page */
    private function preview(string $slug, AdventureKind $kind = AdventureKind::Trip): ?string
    {
        return $this->public->contentAt(Slug::fromTrusted($slug), $kind)?->preview;
    }

    /** The cover to be made a preview of at so many minutes past noon, when one is tried again after ten. */
    private function nextCover(int $minutes): ?Cover
    {
        $now = new DateTimeImmutable(self::NOON)->modify("$minutes minutes");

        return $this->previews->next($now->modify('-10 minutes'), $now);
    }

    private function leadsTo(string $slug): ?string
    {
        return $this->public->contentAt(Slug::fromTrusted($slug), AdventureKind::Trip)?->slug->asString();
    }

    private function trip(): AdventureId
    {
        $trip = new Trip(
            $this->trips->nextId(),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable(self::NOON),
        );
        $this->trips->add($trip);

        return AdventureId::of($trip);
    }

    private function trail(): AdventureId
    {
        $trail = new Trail(
            $this->trails->nextId(),
            Name::fromTrusted('Silver Way'),
            TrailKind::OnFoot,
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            null,
            new DateTimeImmutable(self::NOON),
        );
        $this->trails->add($trail, self::line());

        return AdventureId::of($trail);
    }

    private function lake(): AdventureId
    {
        $lake = InventedLake::with();
        $this->lakes->add($lake);

        return AdventureId::of($lake);
    }

    private static function line(): TrailLine
    {
        $points = [[10.0, 20.0, 100.0], [10.0, 20.1, 120.0]];
        $line = TrailLine::drawn([new DrawnStage(1, 'North Gate, Mill', $points)], []);
        self::assertInstanceOf(TrailLine::class, $line);

        return $line;
    }

    private static function sitePage(
        AdventureId $adventure,
        string $slug,
        string $key,
        bool $withNotes = true,
        ?TrailSource $source = null,
    ): SitePage {
        return new SitePage(
            $adventure,
            Slug::fromTrusted($slug),
            $withNotes,
            new DateTimeImmutable(self::NOON),
            $key,
            $adventure->kind === AdventureKind::Trail ? $source ?? self::club() : null,
        );
    }

    private static function club(): TrailSource
    {
        return TrailSource::fromTrusted('Lantern Club', 'https://lanterns.example.org/');
    }

    /** @param array<string, Photo> $pictures */
    private static function copy(
        string $what,
        string $position,
        array $pictures = [],
        ?string $cover = null,
    ): PublicCopy {
        return new PublicCopy(['card' => $what], ['content' => $what], $position, $pictures, $cover);
    }

    /**
     * A lake has no card, and no place in the list of adventures.
     *
     * @param array<string, Photo> $pictures
     */
    private static function lakeCopy(string $name, array $pictures = [], ?string $cover = null): PublicCopy
    {
        return new PublicCopy(null, ['kind' => 'LAKE', 'name' => $name], null, $pictures, $cover);
    }

    /** What the services say, with everything there is and with as little as there can be. */
    private static function source(): SiteSource
    {
        $at = new DateTimeImmutable('2026-05-01T09:00:00+01:00');

        return new SiteSource(
            [
                new Activity(
                    HubId::fromTrusted('a1'),
                    'cycling',
                    'Coast road',
                    $at,
                    7200,
                    40_000.5,
                    310.5,
                    ['_p~iF~ps|U_ulLnnqC'],
                    new Weather(18.0, 12.5, 21.0, 17.0, Sky::MostlyClear, true, 3.5, 7.0, 270),
                    [new TownReached('t1', 'Mill', 'XW', true)],
                    [
                        new SummitReached('s1', 'Owl Rock', false, 400, Position::fromTrusted(10.5, 20.0), true),
                        new SummitReached('s2', 'Low Pass', true, null, Position::fromTrusted(10.0, 20.5), false),
                    ],
                ),
                new Activity(HubId::fromTrusted('a2'), 'hiking', 'Walk', $at, 60, 0.0, null, [], null, [], [], $at),
            ],
            ['a1' => [100, 250, 120], 'a2' => []],
            ['p1' => self::photo('p1'), 'p2' => self::photo('p2', isFull: false)],
            ['p1' => HubId::fromTrusted('a1')],
            ['p1' => new OnWay(HubId::fromTrusted('a1'), 0.375)],
        );
    }

    /** @param bool $isFull with a large picture, a clip, a size and a place */
    private static function photo(string $id, bool $isFull = true): Photo
    {
        return new Photo(
            HubId::fromTrusted($id),
            new DateTimeImmutable('2026-05-01T10:00:00+00:00'),
            false,
            $isFull ? Position::fromTrusted(10.0, 20.0) : null,
            $isFull ? 400 : null,
            $isFull ? 300 : null,
            $isFull ? "large $id" : null,
            base64_encode("small $id"),
            $isFull ? "clip $id" : null,
        );
    }

    /**
     * @param array<string, Photo> $photos
     * @return list<array<mixed>>
     */
    private static function withoutThumbnails(array $photos): array
    {
        return array_values(array_map(
            static fn (Photo $photo): array => [...get_object_vars($photo), 'thumbnail' => null],
            $photos,
        ));
    }
}
