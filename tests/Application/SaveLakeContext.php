<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\RemoveLake;
use App\Application\SaveLake\Data\LakeToSave;
use App\Domain\AdventureId;
use App\Domain\DrawnWater;
use App\Domain\HubId;
use App\Domain\Lakes;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\Slug;
use App\Domain\TrailFiles;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\InventedLap;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Psr\Clock\ClockInterface;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SaveLake and RemoveLake use cases (features/save_lake.feature). */
final class SaveLakeContext implements Context
{
    private const string NOT_THERE = '0198c2a0-0000-4000-8000-000000000009';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $last,
        private readonly Lakes $lakes,
        private readonly OpenLake $open,
        private readonly SitePages $pages,
    ) {
    }

    #[Given('/^the lake file "([^"]+)" with (.+)$/')]
    public function theFile(string $file, string $what, InMemoryFiles $files): void
    {
        $corners = [[10.0, 20.0], [10.0, 20.02], [10.02, 20.02]];
        $files->files[$file] = match ($what) {
            'no GPX in it' => 'Dear diary',
            'only a way' => InventedLap::file(InventedLap::track('way', [...$corners, $corners[0]])),
            'a shore that is not closed' => InventedLap::file(
                InventedLap::track('shore', [...$corners, [10.02, 20.0]]),
            ),
            'a shore that is there and back' => InventedLap::file(
                InventedLap::track('shore', [$corners[0], $corners[1], $corners[0]]),
            ),
            'a shore along one way and back' => InventedLap::file(
                InventedLap::track('shore', [...$corners, $corners[1], $corners[0]]),
            ),
            'a shore of one place only' => InventedLap::file(
                InventedLap::track('shore', array_fill(0, 6, $corners[0])),
            ),
            'a shore around a puddle as well' => InventedLap::file(
                InventedLap::track('shore', [...$corners, $corners[0]]),
                InventedLap::track('shore', [
                    [10.01, 20.01],
                    [10.01, 20.01003],
                    [10.01003, 20.01003],
                    [10.01003, 20.01],
                    [10.01, 20.01],
                ]),
            ),
            'a shore that is not on earth' => InventedLap::file(
                InventedLap::track('shore', [...$corners, $corners[0]], north: 90.0),
            ),
            default => throw new LogicException("There is no such file: $what"),
        };
    }

    #[When('the owner puts in the lake :name, :km km around, from :file')]
    public function theOwnerPutsIn(string $name, int $km, string $file): void
    {
        $this->open->save(new LakeToSave(null, $name, 1000.0 * $km, 'Europe/London', fileId: $file));
    }

    #[When('/^the owner puts in a lake without its (name|length|time zone|file)$/')]
    public function theOwnerPutsInWithout(string $what): void
    {
        $this->open->save(new LakeToSave(
            null,
            $what === 'name' ? null : 'Mirror Lake',
            $what === 'length' ? null : 11_000.0,
            $what === 'time zone' ? null : 'Europe/London',
            fileId: $what === 'file' ? null : 'mirror.gpx',
        ));
    }

    #[When('the owner says the lake is the place :spot, has a page, and about it :text')]
    public function theOwnerSays(string $spot, string $text): void
    {
        $this->open->save(new LakeToSave($this->id(), text: $text, spotId: $spot, hasPage: true));
    }

    #[When('the owner calls the lake :name')]
    public function theOwnerCallsIt(string $name): void
    {
        $this->open->save(new LakeToSave($this->id(), $name));
    }

    #[When('the owner takes the text about the lake away')]
    public function theOwnerTakesTheTextAway(): void
    {
        $this->open->save(new LakeToSave($this->id(), text: ''));
    }

    #[When('the owner says the lake has no page')]
    public function theOwnerSaysItHasNone(): void
    {
        $this->open->save(new LakeToSave($this->id(), hasPage: false));
    }

    #[When("/^the owner changes the lake's (.+)$/")]
    public function theOwnerChanges(string $what): void
    {
        $this->open->save(match ($what) {
            'name to nothing' => new LakeToSave($this->id(), name: ' '),
            'length to nothing' => new LakeToSave($this->id(), loopMeters: 0.0),
            'length to around the world' => new LakeToSave($this->id(), loopMeters: 4e7),
            'time zone to nowhere' => new LakeToSave($this->id(), timeZone: 'Nowhere'),
            'text to a whole book' => new LakeToSave($this->id(), text: str_repeat('Fog ', 100)),
            'place to visit to nothing' => new LakeToSave($this->id(), spotId: ''),
            default => throw new LogicException("There is no such change: $what"),
        });
    }

    #[When('the owner changes a lake that is not there')]
    public function theOwnerChangesNone(): void
    {
        $this->open->save(new LakeToSave(self::NOT_THERE, 'Golden Lake'));
    }

    #[When('the owner removes a lake that is not there')]
    public function theOwnerRemovesNone(): void
    {
        $this->last->value = $this->pipelines->run(RemoveLake::class, new LakeToRemove(self::NOT_THERE));
    }

    #[Given('the lake has a page, and it is on the site')]
    public function itIsOnTheSite(ClockInterface $clock): void
    {
        $this->open->save(new LakeToSave($this->id(), hasPage: true));
        $slug = Slug::fromTrusted('around-mirror-lake');
        $page = new SitePage(AdventureId::of($this->open->lake()), $slug, true, $clock->now(), 'key', null);
        Assert::true($this->pages->keep($page, static fn () => null));
        Assert::notNull($this->pages->of($page->adventure));
    }

    #[Then('the lake is not on the site')]
    public function itIsNotOnTheSite(): void
    {
        Assert::false($this->open->lake()->hasPage);
        Assert::null($this->pages->of(AdventureId::of($this->open->lake())));
    }

    #[Then('the lake has the water of :file and the way suggested there')]
    public function itHasTheWaterOf(string $file, TrailFiles $files): void
    {
        $drawn = $files->lake(HubId::fromTrusted($file));
        Assert::isInstanceOf($drawn, DrawnWater::class);
        $lake = $this->open->lake();
        Assert::same($lake->outline, $drawn->outline($lake->loopMeters));
        Assert::same($lake->way, $drawn->way($lake->loopMeters));
        Assert::count($lake->way, 1);
    }

    #[Then('it has no page of its own, no text and no place to visit')]
    public function itHasNothingElse(): void
    {
        $lake = $this->open->lake();
        Assert::false($lake->hasPage);
        Assert::true($lake->text->isNone());
        Assert::null($lake->spot);
    }

    #[Then('the lake is the place :spot, has a page, and about it stands :text')]
    public function itIs(string $spot, string $text): void
    {
        $lake = $this->open->lake();
        Assert::same($lake->spot?->asString(), $spot);
        Assert::true($lake->hasPage);
        Assert::same($lake->text->asString(), $text);
    }

    #[Then('there are no lakes')]
    public function thereAreNone(): void
    {
        Assert::isEmpty($this->lakes->all());
    }

    private function id(): string
    {
        return $this->open->lake()->id->asString();
    }
}
