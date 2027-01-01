<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AnswerActivity\AnswerActivity;
use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Application\ChangeTrail\ChangeTrail;
use App\Application\ChangeTrail\Data\TrailChange;
use App\Application\ChooseOutingMainPhoto\ChooseOutingMainPhoto;
use App\Application\ChooseOutingMainPhoto\Data\OutingMainPhoto;
use App\Application\ChooseOutingPhotos\ChooseOutingPhotos;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Application\DrawTrail\Data\TrailToDraw;
use App\Application\DrawTrail\DrawTrail;
use App\Application\NoteOuting\Data\OutingNote;
use App\Application\NoteOuting\NoteOuting;
use App\Application\RemoveTrail\Data\TrailToRemove;
use App\Application\RemoveTrail\RemoveTrail;
use App\Domain\Activity;
use App\Infrastructure\InMemory\InMemoryActivities;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the ChangeTrail, AnswerActivity, NoteOuting, ChooseOutingPhotos, ChooseOutingMainPhoto, DrawTrail and
 * RemoveTrail use cases (features/change_trail.feature).
 */
final class ChangeTrailContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryActivities $activities,
        private readonly OpenTrail $open,
        private readonly LastResult $last,
    ) {
    }

    #[When('/^the owner says "([^"]+)" is (not )?part of the trail$/')]
    public function theOwnerSays(string $name, string $not = ''): void
    {
        $this->last->value = $this->pipelines->run(
            AnswerActivity::class,
            new AnswerToKeep($this->open->id(), $this->idOf($name), $not === ''),
        );
    }

    #[When('the owner says an activity that does not exist is part of the trail')]
    public function theOwnerSaysNothing(): void
    {
        $this->last->value = $this->pipelines->run(
            AnswerActivity::class,
            new AnswerToKeep($this->open->id(), 'nothing', true),
        );
    }

    #[When('/^the owner calls the trail "([^"]+)", writes "([^"]+)" and says it is (\d+) m long$/')]
    public function theOwnerChangesIt(string $name, string $text, int $meters): void
    {
        $this->change(new TrailChange($this->open->id(), $name, $text, $meters));
    }

    #[When('the owner takes the official length away')]
    public function theOwnerTakesTheLengthAway(): void
    {
        $this->change(new TrailChange($this->open->id(), officialMeters: 0));
    }

    #[When('/^the owner changes the trail\'s (.+)$/')]
    public function theOwnerChanges(string $what): void
    {
        $id = $this->open->id();
        $this->change(match ($what) {
            'name to nothing' => new TrailChange($id, name: ''),
            'length to less than nothing' => new TrailChange($id, officialMeters: -1),
            'length to around the world' => new TrailChange($id, officialMeters: 40_000_000),
            'cover to a photo that is not on it' => new TrailChange($id, coverPhotoId: 'photo-1'),
            default => throw new LogicException("There is no such change: $what"),
        });
    }

    #[When('/^the owner makes photo (\d+) the cover of the trail$/')]
    public function theOwnerMakesTheCover(int $number): void
    {
        $this->change(new TrailChange($this->open->id(), coverPhotoId: "photo-$number"));
    }

    #[When('the owner notes :note about :name')]
    public function theOwnerNotes(string $note, string $name): void
    {
        $this->last->value = $this->pipelines->run(
            NoteOuting::class,
            new OutingNote($this->open->id(), $this->idOf($name), $note),
        );
    }

    #[When('/^the owner chooses photos (\d+) and (\d+) of "([^"]+)"$/')]
    public function theOwnerChooses(int $one, int $other, string $name): void
    {
        $this->choose($name, ["photo-$one", "photo-$other"]);
    }

    #[When('the owner chooses no photos of :name')]
    public function theOwnerChoosesNone(string $name): void
    {
        $this->choose($name, []);
    }

    #[When('/^the owner makes photo (\d+) the main one of "([^"]+)"$/')]
    public function theOwnerMakesItMain(int $number, string $name): void
    {
        $this->chooseMain($name, "photo-$number");
    }

    #[When('/^the owner takes back the main photo of "([^"]+)"$/')]
    public function theOwnerTakesTheMainOneBack(string $name): void
    {
        $this->chooseMain($name, null);
    }

    #[When('the owner draws the trail from :file')]
    public function theOwnerDraws(string $file): void
    {
        $this->last->value = $this->pipelines->run(DrawTrail::class, new TrailToDraw($this->open->id(), $file));
    }

    #[When('the owner removes the trail')]
    public function theOwnerRemovesIt(): void
    {
        $this->last->value = $this->pipelines->run(RemoveTrail::class, new TrailToRemove($this->open->id()));
    }

    #[Then('/^about it stands "([^"]+)", and (?:no official length|that it is officially (\d+) m long)$/')]
    public function aboutItStands(string $text, ?string $meters = null): void
    {
        $trail = $this->open->page()->trail;
        Assert::same($trail->text->asString(), $text);
        Assert::same($trail->officialMeters, $meters === null ? null : (int) $meters);
    }

    #[Then('about :name stands :note')]
    public function aboutAnOutingStands(string $name, string $note): void
    {
        Assert::same($this->open->outing($name)->note->asString(), $note);
    }

    #[Then('/^the cover of the trail is photo (\d+)$/')]
    public function theCoverIs(int $number): void
    {
        Assert::same($this->open->page()->cover?->id->asString(), "photo-$number");
    }

    #[Then('/^the main photo of "([^"]+)" is photo (\d+)$/')]
    public function theMainOneIs(string $name, int $number): void
    {
        Assert::same($this->open->outing($name)->mainPhoto()?->photo->id->asString(), "photo-$number");
    }

    #[Then('/^"([^"]+)" has no main photo$/')]
    public function thereIsNoMainOne(string $name): void
    {
        Assert::null($this->open->outing($name)->mainPhoto());
    }

    #[Then('/^the photos of "([^"]+)" are still the hub\'s suggestion$/')]
    public function theyAreASuggestion(string $name): void
    {
        Assert::false($this->open->outing($name)->arePhotosChosen);
    }

    private function change(TrailChange $change): void
    {
        $this->last->value = $this->pipelines->run(ChangeTrail::class, $change);
    }

    /** @param list<string> $ids */
    private function choose(string $name, array $ids): void
    {
        $this->last->value = $this->pipelines->run(
            ChooseOutingPhotos::class,
            new OutingPhotos($this->open->id(), $this->idOf($name), $ids),
        );
    }

    private function chooseMain(string $name, ?string $id): void
    {
        $this->last->value = $this->pipelines->run(
            ChooseOutingMainPhoto::class,
            new OutingMainPhoto($this->open->id(), $this->idOf($name), $id),
        );
    }

    private function idOf(string $name): string
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name === $name,
        )?->id->asString() ?? throw new LogicException("There is no activity $name");
    }
}
