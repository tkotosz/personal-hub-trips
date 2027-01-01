<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindPublicAddress\Data\PublicAddressQuery;
use App\Application\FindPublicAddress\FindPublicAddress;
use App\Application\OpenPublicPage\Data\PublicPageQuery;
use App\Application\OpenPublicPage\OpenPublicPage;
use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\OnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowPublicAdventures\Data\PublicAdventuresQuery;
use App\Application\ShowPublicAdventures\Data\PublicCards;
use App\Application\ShowPublicAdventures\ShowPublicAdventures;
use App\Application\ShowPublicLakePages\Data\PublicLakePages;
use App\Application\ShowPublicLakePages\Data\PublicLakePagesQuery;
use App\Application\ShowPublicLakePages\ShowPublicLakePages;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Application\TakeOffSite\TakeOffSite;
use App\Domain\Activity;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lap;
use App\Domain\Photo;
use App\Domain\PickedPhotos;
use App\Domain\Position;
use App\Domain\PublicPage;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Json;
use App\Tests\Support\InventedLake;
use App\Tests\Support\InventedLap;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of the laps around a lake on the owner's site (features/show_lake_on_site.feature). */
final class LakeOnSiteContext implements Context
{
    /** @var list<string> what visitors knew the pictures by when the page was put on the site first */
    private array $pictures = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OwnersLakes $lakes,
        private readonly LastResult $last,
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
    ) {
    }

    #[Given('these rides were recorded:')]
    public function theseRides(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $name = self::column($row, 'name');
            $start = new DateTimeImmutable(self::column($row, 'started'));
            $end = self::column($row, 'ended') === '' ? null : new DateTimeImmutable(self::column($row, 'ended'));
            $this->activities->activities[] = new Activity(
                HubId::fromTrusted(self::idOf($name)),
                'cycling',
                $name,
                $start,
                $end === null ? 1800 : $end->getTimestamp() - $start->getTimestamp(),
                1000.0 * (float) self::column($row, 'km'),
                50.0,
                ["way of $name"],
                null,
                [],
                [],
                $end,
            );
        }
    }

    #[Given(':ride and :next were one lap around :lake')]
    public function theyWereOneLap(string $ride, string $next, string $lake): void
    {
        $this->lakes->change($this->lakes->named($lake), fn (Lake $lake): Lake
            => $lake->withLap(InventedLake::lap(...array_map(
                static fn (HubId $id): string => $id->asString(),
                $this->lakes->ids($ride, $next),
            ))));
    }

    #[Given('/^"([^"]+)" is (no longer )?kept off the site$/')]
    public function itIsKeptOff(string $ride, string $not = ''): void
    {
        $this->activities->activities = array_map(
            static fn (Activity $known): Activity => $known->name !== $ride ? $known : new Activity(
                $known->id,
                $known->sport,
                $known->name,
                $known->startedAt,
                $known->durationSeconds,
                $known->distanceMeters,
                $known->elevationGainMeters,
                $known->route,
                null,
                [],
                [],
                $known->endedAt,
                $not === '',
            ),
            $this->activities->activities,
        );
    }

    #[Given('/^(\d+) photos were taken on "([^"]+)", and the owner chose (\d+)$/')]
    public function photosWereTaken(int $count, string $ride, int $chosen): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->take($ride, self::idOf("$ride $i"), false);
        }
        $this->choose($ride, $chosen);
    }

    #[Given('a video was taken on :ride, and the owner chose it')]
    public function aVideoWasTaken(string $ride): void
    {
        $this->take($ride, 'photo-1', true);
        $this->lakes->changeLap($ride, static fn (Lap $lap): Lap => $lap->showing(self::picked(['photo-1'])));
    }

    #[When('/^"([^"]+)" is not the fastest, because "([^"]*)"$/')]
    public function itIsNotTheFastest(string $ride, string $why): void
    {
        $this->lakes->changeLap($ride, static fn (Lap $lap): Lap => $lap->notTheFastest(Words::fromTrusted($why)));
    }

    #[When('/^(while the services answer, )?"([^"]+)" has (a|no) page of its own$/')]
    public function itHasAPage(string $while, string $lake, string $page): void
    {
        $this->when($while, fn () => $this->lakes->change($this->lakes->named($lake), static fn (Lake $lake): Lake
            => new Lake(
                $lake->id,
                $lake->name,
                $lake->loopMeters,
                $lake->zone,
                $lake->text,
                $page === 'a',
                $lake->spot,
                $lake->outline,
                $lake->way,
                $lake->createdAt,
                $lake->laps,
            )));
    }

    #[When('/^the owner puts "([^"]+)" on the site( without notes)?$/')]
    public function theOwnerPutsItOn(string $lake, string $without = ''): void
    {
        $this->last->value = $this->pipelines->run(ShowOnSite::class, new AdventureToShow(
            $this->lakes->named($lake)->id->asString(),
            null,
            $without === '',
            null,
            null,
        ));
        if ($this->last->value instanceof OnSite && $this->pictures === []) {
            $this->pictures = $this->picturesOf($this->pages()[0] ?? throw new LogicException('There is no page'));
        }
    }

    #[When('/^(while the services answer, )?the owner takes "([^"]+)" off the site$/')]
    public function theOwnerTakesItOff(string $while, string $lake): void
    {
        $id = $this->lakes->named($lake)->id->asString();
        $this->when($while, function () use ($id): void {
            $taken = $this->pipelines->run(TakeOffSite::class, new AdventureToHide($id));
            Assert::isInstanceOf($taken, AdventureId::class);
        });
    }

    #[When('/^(while the services answer, )?the owner says "(Not a lap|It was a lap)" of "([^"]+)"$/')]
    public function theOwnerSays(string $while, string $what, string $ride): void
    {
        $this->when($while, fn () => $this->lakes->changeLap(
            $ride,
            static fn (Lap $lap): Lap => $lap->said($what === 'It was a lap'),
        ));
    }

    #[When('/^(while the services answer, )?the owner chooses (\d+) photo of "([^"]+)"$/')]
    public function theOwnerChooses(string $while, int $count, string $ride): void
    {
        $this->when($while, fn () => $this->choose($ride, $count));
    }

    #[When('/^(while the services answer, )?the owner removes the lake "([^"]+)"$/')]
    public function theOwnerRemoves(string $while, string $lake): void
    {
        $this->when($while, fn () => $this->lakes->remove($lake));
    }

    #[When('the owner adds :ride as a lap around :lake')]
    public function theOwnerAdds(string $ride, string $lake): void
    {
        $this->lakes->change($this->lakes->named($lake), fn (Lake $lake): Lake
            => $lake->withLap(InventedLake::lap($this->lakes->ride($ride)->id->asString())));
    }

    #[Then('visitors find no lakes')]
    public function visitorsFindNone(): void
    {
        Assert::same($this->pages(), []);
    }

    #[Then('/^visitors find the lakes "([^"]+)"$/')]
    public function visitorsFind(string $slugs): void
    {
        Assert::same(implode(', ', array_map(
            static fn (PublicPage $page): string => $page->slug->asString(),
            $this->pages(),
        )), $slugs);
    }

    #[Then('visitors find nothing among the adventures')]
    public function visitorsFindNoAdventure(): void
    {
        $cards = $this->pipelines->run(ShowPublicAdventures::class, new PublicAdventuresQuery());
        Assert::isInstanceOf($cards, PublicCards::class);
        Assert::same($cards->cards, []);
    }

    #[Then('the address :slug leads to a lake')]
    public function itLeadsToALake(string $slug): void
    {
        $address = $this->pipelines->run(FindPublicAddress::class, new PublicAddressQuery($slug));
        Assert::isInstanceOf($address, PublicPage::class);
        Assert::same(self::read($address)->text('kind'), 'LAKE');
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, AdventureKind::Lake));
        Assert::isInstanceOf($page, PublicPage::class);
        Assert::same($page->json, $this->pages()[0]->json);
    }

    /** The fastest one has a star. */
    #[Then('/^visitors see the laps "([^"]+)" around it, (\d+) km in all$/')]
    public function visitorsSeeTheLaps(string $laps, int $km): void
    {
        $page = $this->page();
        Assert::same(implode(', ', array_map(
            static fn (Json $lap): string => $lap->text('name') . ($lap->isTrue('isFastest') ? '*' : ''),
            $page->list('laps'),
        )), $laps);
        Assert::same($page->in('sums')->number('count'), (float) count($page->list('laps')));
        Assert::same($page->in('sums')->number('distanceMeters'), 1000.0 * $km);
    }

    /** As long as the lap of a ride from a door far away: 12 of its 43 km. */
    #[Then('visitors see :lap only near the lake')]
    public function visitorsSeeOnlyThePart(string $lap): void
    {
        Assert::range($this->lap($lap)->number('distanceMeters'), 11_000.0, 16_000.0);
        foreach ($this->lap($lap)->texts('route') as $line) {
            foreach (EncodedLine::read($line) as [$latitude]) {
                Assert::greaterThan($latitude, InventedLap::SOUTH_OF_THE_LAKE);
            }
        }
    }

    #[Then('visitors read nothing of :one, :two or :three')]
    public function visitorsReadNothingOf(string $one, string $two, string $three): void
    {
        foreach ([$one, $two, $three] as $words) {
            Assert::notContains($this->pages()[0]->json, $words);
        }
    }

    #[Then('/^visitors read "([^"]+)" about it$/')]
    public function visitorsReadAboutIt(string $text): void
    {
        Assert::same($this->page()->text('text'), $text);
    }

    #[Then('/^visitors read "([^"]+)" about "([^"]+)"$/')]
    public function visitorsReadAbout(string $why, string $lap): void
    {
        Assert::same($this->lap($lap)->text('notFastestBecause'), $why);
    }

    #[Then('/^visitors see (\d+) photos? of "([^"]+)"$/')]
    public function visitorsSeePhotosOf(int $count, string $lap): void
    {
        Assert::count($this->lap($lap)->list('photos'), $count);
        Assert::count($this->picturesOf($this->pages()[0]), $count + $this->photosOfOthers($lap));
    }

    #[Then('visitors have no picture of it')]
    public function visitorsHaveNoPicture(): void
    {
        Assert::same($this->picturesOf($this->pages()[0]), []);
        Assert::false($this->page()->has('cover'));
    }

    #[Then('/^visitors can have (none of the|(\d+) of the (\d+)) pictures there were$/')]
    public function visitorsCanHave(string $which, int $count = 0, int $all = 2): void
    {
        Assert::count($this->pictures, $all);
        Assert::count(array_filter($this->pictures, fn (string $name): bool => $this->pipelines->run(
            OpenPublicPicture::class,
            new PublicPictureQuery($name, 'small'),
        ) instanceof OpenedPicture), $count);
    }

    /** @param callable(): mixed $change now, or while the next one asks the services */
    private function when(string $while, callable $change): void
    {
        if ($while === '') {
            $change();
        } else {
            $this->activities->meanwhile = $change(...);
        }
    }

    private function take(string $ride, string $id, bool $isVideo): void
    {
        $this->photos->photos[$id] = new Photo(
            HubId::fromTrusted($id),
            $this->lakes->ride($ride)->startedAt->modify('+' . count($this->photos->photos) . ' minutes'),
            $isVideo,
            Position::fromTrusted(10.0, 20.0),
            400,
            300,
            thumbnail: base64_encode("small $id"),
        );
    }

    /** The first ones of those taken on it. */
    private function choose(string $ride, int $count): void
    {
        $ids = array_filter(
            array_keys($this->photos->photos),
            static fn (string $id): bool => str_starts_with($id, self::idOf($ride)),
        );
        $chosen = self::picked(array_slice(array_values($ids), 0, $count));
        $this->lakes->changeLap($ride, static fn (Lap $lap): Lap => $lap->showing($chosen));
    }

    /** @param list<string> $ids */
    private static function picked(array $ids): ?PickedPhotos
    {
        $picked = PickedPhotos::chosen(array_map(HubId::fromTrusted(...), $ids));
        Assert::isInstanceOf($picked, PickedPhotos::class);

        return $ids === [] ? null : $picked;
    }

    /** @return list<PublicPage> */
    private function pages(): array
    {
        $pages = $this->pipelines->run(ShowPublicLakePages::class, new PublicLakePagesQuery());
        Assert::isInstanceOf($pages, PublicLakePages::class);

        return $pages->pages;
    }

    /** The only one there is. */
    private function page(): Json
    {
        Assert::count($this->pages(), 1);

        return self::read($this->pages()[0]);
    }

    private function lap(string $name): Json
    {
        return array_find(
            $this->page()->list('laps'),
            static fn (Json $lap): bool => $lap->text('name') === $name,
        ) ?? throw new LogicException("Visitors see no lap $name");
    }

    private function photosOfOthers(string $name): int
    {
        return array_sum(array_map(
            static fn (Json $lap): int => $lap->text('name') === $name ? 0 : count($lap->list('photos')),
            $this->page()->list('laps'),
        ));
    }

    /** @return list<string> */
    private function picturesOf(PublicPage $page): array
    {
        $names = [];
        foreach (self::read($page)->list('laps') as $lap) {
            foreach ($lap->list('photos') as $photo) {
                $names[] = $photo->in('picture')->text('name');
            }
        }

        return $names;
    }

    private static function idOf(string $name): string
    {
        return str_replace(' ', '-', $name);
    }

    private static function read(PublicPage $page): Json
    {
        return Json::object(json_decode($page->json, true));
    }

    /** @param array<array-key, mixed> $row */
    private static function column(array $row, string $name): string
    {
        $value = $row[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
