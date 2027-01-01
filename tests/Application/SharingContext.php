<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\OpenSharedPicture\Data\SharedPicture;
use App\Application\OpenSharedPicture\Data\SharedPictureQuery;
use App\Application\OpenSharedPicture\OpenSharedPicture;
use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Application\OpenSharedTrip\OpenSharedTrip;
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewCopy\RenewCopy;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShareTrip\ShareTrip;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrips;
use App\Application\ShowTrips\ShowTrips;
use App\Application\StopSharing\Data\TripToHide;
use App\Application\StopSharing\StopSharing;
use App\Domain\Activity;
use App\Domain\NoSuchTrip;
use App\Domain\Photo;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Json;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\base64_decode;
use function Safe\json_decode;

/** The steps of sharing a trip and of what its guests see (features/share_trip.feature). */
final class SharingContext implements Context
{
    /** @var list<string> the addresses the trip was given, the last one last */
    private array $addresses = [];
    /** What guests knew the photo of a scenario by. */
    private string $picture = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the photo of :time has a large picture')]
    public function thePhotoHasALargePicture(string $time, InMemoryPhotos $photos, InMemoryFiles $pictures): void
    {
        $photo = $this->open->photoOf($time)->photo;
        $photos->photos[$photo->id->asString()] = new Photo(
            $photo->id,
            $photo->takenAt,
            $photo->isVideo,
            $photo->position,
            $photo->width,
            $photo->height,
            'file-1',
            $photos->photos[$photo->id->asString()]->thumbnail,
        );
        $pictures->files = ['file-1' => 'large', 'file-2' => 'not of this trip'];
    }

    #[Given('/^"([^"]+)" is now called "([^"]+)"$/')]
    public function itIsNowCalled(string $name, string $other, InMemoryActivities $activities): void
    {
        $activities->activities = array_map(static fn (Activity $a): Activity => $a->name !== $name ? $a : new Activity(
            $a->id,
            $a->sport,
            $other,
            $a->startedAt,
            $a->durationSeconds,
            $a->distanceMeters,
            $a->elevationGainMeters,
            $a->route,
            $a->weather,
            $a->towns,
            $a->summits,
        ), $activities->activities);
    }

    #[When('/^the owner shares the trip(?: without (photos|notes))?$/')]
    public function theOwnerShares(string $without = ''): void
    {
        $shown = $this->pipelines->run(
            ShareTrip::class,
            new TripToShare($this->open->id(), $without !== 'photos', $without !== 'notes'),
        );
        $this->last->value = $shown;
        if ($shown instanceof ShownTrip) {
            $this->addresses[] = $shown->share?->address->asString() ?? '';
        }
    }

    #[When('the owner stops sharing the trip')]
    public function theOwnerStops(): void
    {
        $this->last->value = $this->pipelines->run(StopSharing::class, new TripToHide($this->open->id()));
    }

    #[When('the shared trips are renewed')]
    public function theyAreRenewed(): void
    {
        Assert::isInstanceOf($this->pipelines->run(RenewCopy::class, new NextCopy()), ShownTrip::class);
    }

    #[When('an hour has passed')]
    public function anHourHasPassed(TestClock $clock): void
    {
        $clock->pass(3601);
    }

    #[Then('no shared trip has to be renewed')]
    public function nothingToRenew(): void
    {
        Assert::isInstanceOf($this->pipelines->run(RenewCopy::class, new NextCopy()), NothingToRenew::class);
    }

    #[Then('/^the list says that it is (not )?shared$/')]
    public function theListSays(string $not = ''): void
    {
        $listed = $this->pipelines->run(ShowTrips::class, new TripsQuery());
        Assert::isInstanceOf($listed, ListedTrips::class);
        Assert::same($listed->trips[0]->isShared, $not === '');
    }

    #[Then('/^the address is (another one|the same)$/')]
    public function theAddressIs(string $what): void
    {
        [$before, $now] = array_slice($this->addresses, -2);
        Assert::same($before === $now, $what === 'the same');
    }

    #[Then('guests see nothing')]
    public function guestsSeeNothing(): void
    {
        Assert::isInstanceOf($this->visit($this->address()), NoSuchTrip::class);
    }

    #[Then('guests see nothing at the address of before')]
    public function guestsSeeNothingThere(): void
    {
        Assert::isInstanceOf($this->visit($this->addresses[0]), NoSuchTrip::class);
    }

    #[Then('/^guests see the trip "([^"]+)" with "([^"]+)"$/')]
    public function guestsSee(string $trip, string $activity): void
    {
        Assert::same($this->page()->text('name'), $trip);
        Assert::same($this->day()->list('activities')[0]->text('name'), $activity);
    }

    #[Then('/^guests read "([^"]+)" and "([^"]+)"$/')]
    public function guestsRead(string $text, string $note): void
    {
        Assert::same([$this->page()->text('text'), $this->day()->text('note')], [$text, $note]);
    }

    #[Then('guests read no notes')]
    public function guestsReadNone(): void
    {
        Assert::same([$this->page()->has('text'), $this->day()->has('note')], [false, false]);
    }

    #[Then('/^guests see (\d+) photos, one of them "([^"]+)"$/')]
    public function guestsSeePhotos(int $count, string $caption): void
    {
        $photos = $this->day()->list('photos');
        Assert::count($photos, $count);
        Assert::same($photos[0]->text('caption'), $caption);
        Assert::true($this->page()->has('cover'));
    }

    #[Then('guests see no photos')]
    public function guestsSeeNoPhotos(): void
    {
        Assert::same($this->day()->list('photos'), []);
        Assert::false($this->page()->has('cover'));
    }

    #[Then('guests see the photo of :time small')]
    public function guestsSeeItSmall(string $time): void
    {
        Assert::startsWith(base64_decode($this->photoOf($time)->text('thumbnail'), true), 'small ');
    }

    #[Then('guests see the photo of :time large')]
    public function guestsSeeItLarge(string $time): void
    {
        $this->picture = $this->photoOf($time)->in('large')->text('id');
        Assert::eq($this->look($this->picture), new SharedPicture('large'));
    }

    #[Then('guests see the photo of :time as the main one of the day')]
    public function guestsSeeItAsTheMainOne(string $time): void
    {
        Assert::same($this->day()->text('mainPhotoId'), $this->photoOf($time)->text('id'));
    }

    #[Then('guests see no main photo of the day')]
    public function guestsSeeNoMainOne(): void
    {
        Assert::false($this->day()->has('mainPhotoId'));
    }

    #[Then('guests cannot have another picture')]
    public function guestsCannotHaveAnother(): void
    {
        // neither a file by its own id nor a photo without a large one
        foreach (['file-1', 'file-2', $this->day()->list('photos')[1]->text('id')] as $name) {
            Assert::isInstanceOf($this->look($name), NoSuchTrip::class);
        }
    }

    #[Then('guests can no longer have that photo')]
    public function guestsCannotHaveIt(): void
    {
        Assert::isInstanceOf($this->look($this->picture), NoSuchTrip::class);
    }

    private function address(): string
    {
        return array_last($this->addresses) ?? '';
    }

    private function visit(string $address): mixed
    {
        return $this->pipelines->run(OpenSharedTrip::class, new SharedTripQuery($address));
    }

    private function look(string $name): mixed
    {
        return $this->pipelines->run(OpenSharedPicture::class, new SharedPictureQuery($this->address(), $name));
    }

    private function page(): Json
    {
        $content = $this->visit($this->address());
        Assert::isInstanceOf($content, SharedContent::class);

        return Json::object(json_decode($content->json, true));
    }

    private function day(): Json
    {
        return $this->page()->list('days')[0];
    }

    private function photoOf(string $time): Json
    {
        $photo = array_find(
            $this->day()->list('photos'),
            static fn (Json $photo): bool => str_contains($photo->text('takenAt'), "T$time:"),
        );
        Assert::notNull($photo);

        return $photo;
    }
}
