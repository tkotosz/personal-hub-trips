<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CaptionPhoto\CaptionPhoto;
use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Application\ChangeTrip\ChangeTrip;
use App\Application\ChangeTrip\Data\TripChange;
use App\Application\ChooseMainPhoto\ChooseMainPhoto;
use App\Application\ChooseMainPhoto\Data\MainPhoto;
use App\Application\ChoosePhotos\ChoosePhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Domain\Photo;
use App\Infrastructure\InMemory\InMemoryPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the ChoosePhotos, ChooseMainPhoto and CaptionPhoto use cases, and of the cover
 * (features/choose_photos.feature).
 */
final class PhotosContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryPhotos $photos,
        private readonly OpenTrip $open,
        private readonly LastResult $last,
    ) {
    }

    #[When('/^the owner chooses the photos of "([^"]+)" for day (\d+)$/')]
    public function theOwnerChooses(string $times, int $day): void
    {
        $this->choose($day, array_map($this->idOf(...), explode(', ', $times)));
    }

    #[When('/^the owner chooses no photos for day (\d+)$/')]
    public function theOwnerChoosesNone(int $day): void
    {
        $this->choose($day, []);
    }

    #[When('/^the owner chooses a photo that does not exist for day (\d+)$/')]
    public function theOwnerChoosesWhatIsNone(int $day): void
    {
        $this->choose($day, ['nothing']);
    }

    #[When('/^the owner chooses all photos of day (\d+)$/')]
    public function theOwnerChoosesAll(int $day): void
    {
        $trip = $this->open->trip();
        $chosen = $trip->period->days[$day - 1] ?? throw new LogicException('No such day');
        $this->choose($day, array_map(
            static fn (Photo $photo): string => $photo->id->asString(),
            $this->photos->in($chosen->in($trip->zone))->answer(),
        ));
    }

    #[When('the owner makes the photo of :time the cover')]
    public function theOwnerMakesTheCover(string $time): void
    {
        $this->last->value = $this->pipelines->run(
            ChangeTrip::class,
            new TripChange($this->open->id(), coverPhotoId: $this->idOf($time)),
        );
    }

    #[When('/^the owner makes the photo of "([^"]+)" the main one of day (\d+)$/')]
    public function theOwnerMakesItMain(string $time, int $day): void
    {
        $this->chooseMain($day, $this->idOf($time));
    }

    #[When('/^the owner takes back the main photo of day (\d+)$/')]
    public function theOwnerTakesTheMainOneBack(int $day): void
    {
        $this->chooseMain($day, null);
    }

    #[When('/^the owner writes "([^"]*)" under the photo of "([^"]+)"$/')]
    public function theOwnerWritesUnder(string $caption, string $time): void
    {
        $this->last->value = $this->pipelines->run(
            CaptionPhoto::class,
            new CaptionToWrite($this->open->id(), $this->idOf($time), $caption),
        );
    }

    #[Then('the cover is the photo of :time')]
    public function theCoverIs(string $time): void
    {
        Assert::same($this->open->page()->cover?->photo->id->asString(), $this->idOf($time));
    }

    #[Then('/^the main photo of day (\d+) is the one of "([^"]+)"$/')]
    public function theMainOneIs(int $day, string $time): void
    {
        Assert::same($this->open->shownDay($day)->mainPhoto()?->photo->id->asString(), $this->idOf($time));
    }

    #[Then('/^day (\d+) has no main photo$/')]
    public function thereIsNoMainOne(int $day): void
    {
        Assert::null($this->open->shownDay($day)->mainPhoto());
    }

    #[Then('/^under the photo of "([^"]+)" stands (?:nothing|"([^"]+)")$/')]
    public function underItStands(string $time, string $caption = ''): void
    {
        Assert::same($this->open->photoOf($time)->caption->asString(), $caption);
    }

    #[Then('it did not work')]
    public function itDidNotWork(): void
    {
        Assert::isInstanceOf($this->last->value, BrokenPipe::class);
    }

    /** @param list<string> $ids */
    private function choose(int $day, array $ids): void
    {
        $this->last->value = $this->pipelines->run(
            ChoosePhotos::class,
            new PhotosToShow($this->open->id(), $this->open->day($day), $ids),
        );
    }

    private function chooseMain(int $day, ?string $id): void
    {
        $this->last->value = $this->pipelines->run(
            ChooseMainPhoto::class,
            new MainPhoto($this->open->id(), $this->open->day($day), $id),
        );
    }

    /** The photo taken at a time by the trip's clocks, on whichever day. */
    private function idOf(string $time): string
    {
        $zone = $this->open->trip()->zone->zone();

        return array_find(
            $this->photos->photos,
            static fn (Photo $photo): bool => $photo->takenAt->setTimezone($zone)->format('H:i') === $time,
        )?->id->asString() ?? throw new LogicException("There is no photo of $time");
    }
}
