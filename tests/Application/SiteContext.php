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
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewCopy\RenewCopy;
use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowAdventure\ShowAdventure;
use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use App\Application\ShowAdventures\ShowAdventures;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\NamedSource;
use App\Application\ShowOnSite\Data\OnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowPublicAdventures\Data\PublicAdventuresQuery;
use App\Application\ShowPublicAdventures\Data\PublicCards;
use App\Application\ShowPublicAdventures\ShowPublicAdventures;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Application\SuggestSlug\SuggestSlug;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Application\TakeOffSite\TakeOffSite;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchPage;
use App\Domain\PublicPage;
use App\Domain\Slug;
use App\Domain\Uuid;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Json;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/**
 * The steps of the owner's site and of what its visitors see (features/show_on_site.feature and
 * show_trail_on_site.feature).
 */
final class SiteContext implements Context
{
    /** @var list<string> what visitors knew the pictures by when it was put on the site first */
    private array $pictures = [];
    /** Who the owner says made the trail; null: they don't say. */
    private ?NamedSource $source = null;
    private bool $saysPhotos = true;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $trip,
        private readonly OpenTrail $trail,
        private readonly LastResult $last,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('/^it is "(\d{4}-\S+)"$/')]
    public function itIs(string $time): void
    {
        $this->clock->set($time);
    }

    #[Given('the other services are out of reach')]
    public function theyAreOutOfReach(InMemoryActivities $activities, InMemoryPhotos $photos): void
    {
        $activities->isReachable = false;
        $photos->isReachable = false;
    }

    #[When('the other services answer again')]
    public function theyAnswer(InMemoryActivities $activities, InMemoryPhotos $photos): void
    {
        $activities->isReachable = true;
        $photos->isReachable = true;
    }

    /** As the worker does, and every change of the trip: the page the owner has open stays as it is. */
    #[Given('/^the (trip|trail) is put together anew, without the owner looking$/')]
    public function itIsPutTogether(string $what): void
    {
        $id = Uuid::fromTrusted($this->idOf($what));
        $this->pipelines->run(
            ShowAdventure::class,
            new AdventureQuery($what === 'trail' ? AdventureId::trail($id) : AdventureId::trip($id)),
        );
    }

    #[Given('the app does not say which photos the page shows')]
    public function theAppDoesNotSay(): void
    {
        $this->saysPhotos = false;
    }

    #[Given('/^the owner says that "([^"]*)" made the trail, with the website "([^"]*)"$/')]
    public function theOwnerSaysWhoMadeIt(string $name, string $url): void
    {
        $this->source = new NamedSource($name, $url);
    }

    #[Given('the owner does not say who made the trail')]
    public function theOwnerDoesNotSay(): void
    {
        $this->source = null;
    }

    #[When('/^the owner puts the (trip|trail) on the site( without notes)?(?: as "([^"]+)")?$/')]
    public function theOwnerPutsItOn(string $what, string $without = '', ?string $slug = null): void
    {
        $seen = $what === 'trail' ? $this->trail->seen : $this->trip->seen;
        $this->last->value = $this->pipelines->run(ShowOnSite::class, new AdventureToShow(
            $this->idOf($what),
            $slug,
            $without === '',
            $this->source,
            $this->saysPhotos ? $seen : null,
        ));
        if ($this->last->value instanceof OnSite && $this->pictures === []) {
            $this->pictures = $this->picturesOf($this->page());
        }
    }

    #[When('/^the owner takes the (trip|trail) off the site$/')]
    public function theOwnerTakesItOff(string $what): void
    {
        $this->last->value = $this->pipelines->run(TakeOffSite::class, new AdventureToHide($this->idOf($what)));
    }

    #[When('the site is renewed')]
    public function itIsRenewed(): void
    {
        $renewed = $this->pipelines->run(RenewCopy::class, new NextCopy());
        Assert::true(
            $renewed instanceof ShownTrip || $renewed instanceof ShownTrail || $renewed instanceof ShownLake,
        );
    }

    #[When("the site can't be renewed")]
    public function itCantBeRenewed(): void
    {
        Assert::isInstanceOf($this->pipelines->run(RenewCopy::class, new NextCopy()), BrokenPipe::class);
    }

    #[Then('nothing on the site has to be renewed')]
    public function nothingToRenew(): void
    {
        Assert::isInstanceOf($this->pipelines->run(RenewCopy::class, new NextCopy()), NothingToRenew::class);
    }

    #[Then('/^the owner reads that (all of it is on the site|the rest follows)$/')]
    public function theOwnerReads(string $what): void
    {
        Assert::isInstanceOf($this->last->value, OnSite::class);
        Assert::same($this->last->value->isPending, $what === 'the rest follows');
    }

    #[Then('there is no such trip, trail or lake')]
    public function thereIsNone(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchAdventure::class);
    }

    #[Then('the list of adventures says that it is on the site')]
    public function theListSays(): void
    {
        $listed = $this->pipelines->run(ShowAdventures::class, new AdventuresQuery());
        Assert::isInstanceOf($listed, ListedAdventures::class);
        Assert::true($listed->adventures[0]->isOnSite);
    }

    #[Then('/^its address would be "([^"]+)"$/')]
    public function itsAddressWouldBe(string $slug): void
    {
        $this->trip->open();
        $suggested = $this->pipelines->run(SuggestSlug::class, new SlugQuery($this->trip->page()));
        Assert::isInstanceOf($suggested, Slug::class);
        Assert::same($suggested->asString(), $slug);
    }

    #[Then('visitors find nothing')]
    public function visitorsFindNothing(): void
    {
        Assert::same($this->cards(), []);
    }

    #[Then('/^visitors find "([^"]+)"$/')]
    public function visitorsFind(string $slugs): void
    {
        $found = array_map(static fn (PublicPage $card): string => $card->slug->asString(), $this->cards());
        sort($found);
        Assert::same(implode(', ', $found), $slugs);
    }

    #[Then('/^the address "([^"]+)" leads to "([^"]+)"$/')]
    public function theAddressLeadsTo(string $slug, string $other): void
    {
        $page = $this->pipelines->run(FindPublicAddress::class, new PublicAddressQuery($slug));
        Assert::isInstanceOf($page, PublicPage::class);
        Assert::same($page->slug->asString(), $other);
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, AdventureKind::Trip));
        Assert::isInstanceOf($page, PublicPage::class);
        Assert::same($page->slug->asString(), $other);
    }

    #[Then('/^the address "([^"]+)" leads nowhere$/')]
    public function theAddressLeadsNowhere(string $slug): void
    {
        $address = $this->pipelines->run(FindPublicAddress::class, new PublicAddressQuery($slug));
        Assert::isInstanceOf($address, NoSuchPage::class);
        foreach (AdventureKind::cases() as $kind) {
            $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, $kind));
            Assert::isInstanceOf($page, NoSuchPage::class);
        }
    }

    #[Then('/^visitors see the days "([^"]*)" and (\d+) km$/')]
    public function visitorsSeeTheDays(string $days, int $km): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Json $day): string => (int) $day->number('number') . ' '
                . ($day->has('title') ? $day->text('title') : ''),
            $this->page()->list('days'),
        )), $days);
        Assert::same($this->page()->number('distanceMeters'), 1000.0 * $km);
        Assert::same($this->card()->number('distanceMeters'), 1000.0 * $km);
        Assert::same($this->card()->number('dayCount'), (float) count($this->page()->list('days')));
    }

    #[Then('/^for visitors the trip (?:goes on|is over since (\S+))$/')]
    public function itGoesOn(?string $last = null): void
    {
        foreach ([$this->page(), $this->card()] as $copy) {
            Assert::same($copy->text('state'), $last === null ? 'ONGOING' : 'FINISHED');
            Assert::same($copy->has('to') ? $copy->text('to') : null, $last);
        }
    }

    #[Then('/^visitors read "([^"]+)" and "([^"]+)"$/')]
    public function visitorsRead(string $text, string $note): void
    {
        Assert::same(
            [$this->page()->text('text'), $this->card()->text('text'), $this->day(1)->text('note')],
            [$text, $text, $note],
        );
    }

    #[Then('visitors read no notes')]
    public function visitorsReadNone(): void
    {
        Assert::same(
            [$this->page()->has('text'), $this->card()->has('text'), $this->day(1)->has('note')],
            [false, false, false],
        );
    }

    #[Then('/^visitors see (no|\d+) photos? of day (\d+)$/')]
    public function visitorsSeePhotos(string $count, int $day): void
    {
        Assert::count($this->day($day)->list('photos'), (int) $count);
    }

    #[Then('/^visitors see the photos of "([^"]+)" on day (\d+)$/')]
    public function visitorsSeeThePhotosOf(string $times, int $day): void
    {
        $this->trip->open();
        $chosen = $this->trip->shownDay($day);
        Assert::true($chosen->arePhotosChosen);
        Assert::same(implode(', ', array_map($this->trip->timeOf(...), $chosen->photos)), $times);
        Assert::count($this->day($day)->list('photos'), count($chosen->photos));
    }

    #[Then("/^the photos of day (\d+) are still the hub's suggestion$/")]
    public function theyAreASuggestion(int $day): void
    {
        $this->trip->open();
        Assert::false($this->trip->shownDay($day)->arePhotosChosen);
    }

    #[Then('/^visitors see a photo of day (\d+) at ([\d.]+), ([\d.]+)$/')]
    public function visitorsSeeAPhotoAt(int $day, float $latitude, float $longitude): void
    {
        $place = $this->day($day)->list('photos')[0]->in('position');
        Assert::eq(
            [round($place->number('latitude'), 5), round($place->number('longitude'), 5)],
            [$latitude, $longitude],
        );
    }

    #[Then('/^visitors see no place of the photos of day (\d+)$/')]
    public function visitorsSeeNoPlace(int $day): void
    {
        foreach ($this->day($day)->list('photos') as $photo) {
            Assert::false($photo->has('position'));
        }
    }

    #[Then('/^visitors read (?:nothing under the photos|"([^"]+)" under a photo) of day (\d+)$/')]
    public function visitorsReadUnder(string $caption, int $day): void
    {
        $captions = array_map(static fn (Json $photo): string => $photo->text('caption'), array_filter(
            $this->day($day)->list('photos'),
            static fn (Json $photo): bool => $photo->has('caption'),
        ));
        Assert::same(implode(', ', $captions), $caption);
    }

    #[Then('/^visitors can have (\d+) pictures? of the (\d+) there were$/')]
    public function visitorsCanHave(int $count, int $all): void
    {
        Assert::count($this->pictures, $all);
        Assert::count(array_filter(
            $this->pictures,
            fn (string $name): bool => $this->look($name, 'small') instanceof OpenedPicture,
        ), $count);
    }

    #[Then('/^visitors read that "([^"]+)" went from "([^"]+)" to "([^"]+)"$/')]
    public function visitorsReadWhen(string $name, string $from, string $to): void
    {
        $activity = array_find(
            $this->day(1)->list('activities'),
            static fn (Json $activity): bool => $activity->text('name') === $name,
        );
        Assert::same([$activity?->text('startedAt'), $activity?->text('endedAt')], [$from, $to]);
        Assert::same($this->page()->text('timeZone'), $this->trip->trip()->zone->asString());
    }

    #[Then('/^visitors read that the photos were taken at "([^"]+)"$/')]
    public function visitorsReadWhenTheyWereTaken(string $times): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Json $photo): string => $photo->text('takenAt'),
            $this->day(1)->list('photos'),
        )), $times);
    }

    #[Then('visitors read no times')]
    public function visitorsReadNoTimes(): void
    {
        Assert::false($this->page()->has('timeZone'));
        foreach ($this->page()->list('days') as $day) {
            foreach ([...$day->list('activities'), ...$day->list('photos')] as $told) {
                Assert::same(
                    [$told->has('startedAt'), $told->has('endedAt'), $told->has('takenAt'), $told->has('alongMeters')],
                    [false, false, false, false],
                );
            }
        }
    }

    #[Then('/^visitors (cannot|can) have the photo of "([^"]+)" large$/')]
    public function visitorsCanHaveItLarge(string $can, string $time): void
    {
        $page = $this->pipelines->run(
            OpenPublicPage::class,
            new PublicPageQuery('silver-coast-2026', AdventureKind::Trip),
        );
        Assert::isInstanceOf($page, PublicPage::class);
        // the first photo of the day is the one of that time
        Assert::same($this->trip->timeOf($this->trip->shownDay(1)->photos[0]), $time);
        $picture = $this->day(1)->list('photos')[0]->in('picture');
        $isThere = $can === 'can';
        Assert::same($picture->isTrue('hasLarge'), $isThere);
        Assert::eq(
            $this->look($picture->text('name'), 'large'),
            $isThere ? new OpenedPicture('large') : new NoSuchPage(),
        );
        Assert::isInstanceOf($this->look($picture->text('name'), 'full'), NoSuchPage::class);
        Assert::isInstanceOf($this->look('file-1', 'large'), NoSuchPage::class);
    }

    #[Then('/^visitors see the outings "([^"]*)" and (\d+) km done$/')]
    public function visitorsSeeTheOutings(string $names, int $km): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Json $outing): string => $outing->text('name'),
            $this->page()->list('outings'),
        )), $names);
        foreach ([$this->page(), $this->card()] as $copy) {
            // an outing also does what lies within 150 meters of its two ends, up to the next point
            Assert::range($copy->number('doneMeters'), 1000 * $km - 1, 1000 * $km + 400);
        }
    }

    #[Then('/^for visitors the trail goes on, (\d+) of its (\d+) stages (?:is|are) done$/')]
    public function theTrailGoesOn(int $done, int $all): void
    {
        Assert::same([$this->page()->text('state'), $this->card()->text('state')], ['ONGOING', 'ONGOING']);
        Assert::false($this->card()->has('to'));
        Assert::same($this->card()->in('trail')->number('doneStageCount'), (float) $done);
        Assert::count($this->page()->list('stages'), $all);
        Assert::count(array_filter(
            $this->page()->list('stages'),
            static fn (Json $stage): bool => $stage->isTrue('isDone'),
        ), $done);
    }

    #[Then('for visitors the trail is still ahead')]
    public function theTrailIsAhead(): void
    {
        Assert::same([$this->page()->text('state'), $this->card()->text('state')], ['PLANNED', 'PLANNED']);
        Assert::same([$this->card()->has('from'), $this->card()->has('to')], [false, false]);
        Assert::same($this->card()->texts('done'), []);
        Assert::count($this->card()->texts('ahead'), 1);
        Assert::same($this->page()->list('outings'), []);
    }

    #[Then('/^visitors read (?:nothing|"([^"]+)") about the outing (\d+)$/')]
    public function visitorsReadAbout(string $note, int $outing): void
    {
        $outing = $this->page()->list('outings')[$outing - 1];
        Assert::same($outing->has('note') ? $outing->text('note') : '', $note);
    }

    #[Then('/^visitors see (\d+) photos? of outing (\d+)$/')]
    public function visitorsSeePhotosOf(int $count, int $outing): void
    {
        Assert::count($this->page()->list('outings')[$outing - 1]->list('photos'), $count);
    }

    #[Then('/^visitors see (?:no photo|photo (\d+)) of (day|outing) (\d+) as its main one$/')]
    public function visitorsSeeTheMainOne(string $photo, string $what, int $number): void
    {
        $of = $this->page()->list("{$what}s")[$number - 1];
        if ($photo === '') {
            Assert::false($of->has('mainPhotoId'));

            return;
        }
        $shown = $of->list('photos')[(int) $photo - 1];
        Assert::same($of->text('mainPhotoId'), ($what === 'day' ? $shown : $shown->in('photo'))->text('id'));
    }

    #[Then('/^visitors read that "([^"]+)" made the trail, with the website "([^"]+)"$/')]
    public function visitorsReadWhoMadeIt(string $name, string $url): void
    {
        $source = $this->page()->in('source');
        Assert::same([$source->text('name'), $source->text('url')], [$name, $url]);
    }

    #[Then('visitors read of nobody who made the trip')]
    public function visitorsReadOfNobody(): void
    {
        Assert::false($this->page()->has('source'));
    }

    #[Then('/^the page of the trail says that (nobody|"[^"]+") made it$/')]
    public function thePageSaysWhoMadeIt(string $name): void
    {
        $this->trail->open();
        $source = $this->trail->page()->siteSource;
        Assert::same($source === null ? 'nobody' : "\"{$source->name->asString()}\"", $name);
    }

    #[Then('/^visitors read nothing of "([^"]+)"$/')]
    public function visitorsReadNothingOf(string $name): void
    {
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($this->slug(), AdventureKind::Trail));
        Assert::isInstanceOf($page, PublicPage::class);
        Assert::notContains($page->json . $this->cards()[0]->json, $name);
    }

    private function idOf(string $what): string
    {
        return $what === 'trail' ? $this->trail->id() : $this->trip->id();
    }

    /** @return list<PublicPage> */
    private function cards(): array
    {
        $cards = $this->pipelines->run(ShowPublicAdventures::class, new PublicAdventuresQuery());
        Assert::isInstanceOf($cards, PublicCards::class);

        return $cards->cards;
    }

    private function slug(): string
    {
        return ($this->cards()[0] ?? null)?->slug->asString() ?? '';
    }

    private function card(): Json
    {
        Assert::count($this->cards(), 1);

        return Json::object(json_decode($this->cards()[0]->json, true));
    }

    /** The page of the only one on the site. */
    private function page(): Json
    {
        $slug = $this->slug();
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, AdventureKind::Trip));
        if ($page instanceof NoSuchPage) {
            $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, AdventureKind::Trail));
        }
        Assert::isInstanceOf($page, PublicPage::class);

        return Json::object(json_decode($page->json, true));
    }

    private function day(int $number): Json
    {
        return $this->page()->list('days')[$number - 1];
    }

    /** @return list<string> the names of all pictures on a page */
    private function picturesOf(Json $page): array
    {
        $names = [];
        if ($page->has('days')) {
            foreach ($page->list('days') as $day) {
                foreach ($day->list('photos') as $photo) {
                    $names[] = $photo->in('picture')->text('name');
                }
            }
        } else {
            foreach ($page->list('outings') as $outing) {
                foreach ($outing->list('photos') as $photo) {
                    $names[] = $photo->in('photo')->in('picture')->text('name');
                }
            }
        }

        return $names;
    }

    private function look(string $name, string $size): mixed
    {
        return $this->pipelines->run(OpenPublicPicture::class, new PublicPictureQuery($name, $size));
    }
}
