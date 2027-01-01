<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\HubId;
use App\Domain\Photo;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\InventedLap;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Webmozart\Assert\Assert;

/** Rides around lakes, what the owner does with these, and the laps that are kept: for the features about lakes. */
final class LapsContext implements Context
{
    public function __construct(
        private readonly OpenLake $open,
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryFiles $files,
    ) {
    }

    #[Given('these rides:')]
    public function theseRides(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->activities->activities[] = InventedLap::ride(
                self::column($row, 'id'),
                self::column($row, 'name'),
                self::column($row, 'started'),
                (int) self::column($row, 'minutes'),
                (float) self::column($row, 'km'),
                self::column($row, 'goes'),
                self::column($row, 'sport') ?: 'cycling',
            );
        }
    }

    #[Given('these photos:')]
    public function thesePhotos(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $id = self::column($row, 'id');
            $takenAt = new DateTimeImmutable(self::column($row, 'taken'));
            $this->photos->photos[$id] = new Photo(HubId::fromTrusted($id), $takenAt, false, null, 400, 300);
        }
    }

    #[Given('the activities are out of reach')]
    public function theyAreOutOfReach(): void
    {
        $this->activities->isReachable = false;
    }

    #[Given('the photos are out of reach')]
    public function thePhotosAreOutOfReach(): void
    {
        $this->photos->isReachable = false;
    }

    #[When('the photos can be reached again')]
    public function thePhotosAnswer(): void
    {
        $this->photos->isReachable = true;
    }

    #[Given('the lake file :file')]
    public function theFile(string $file): void
    {
        $this->files->files[$file] = InventedLap::gpx();
    }

    #[Given('the file of another lake :file')]
    public function theFileOfAnother(string $file): void
    {
        $this->files->files[$file] = InventedLap::gpx(isElsewhere: true);
    }

    #[When('the owner adds a lap of :rides')]
    public function theOwnerAdds(string $rides): void
    {
        $this->open->addLap($rides);
    }

    #[When('the owner draws :lake from :file')]
    public function theOwnerDraws(string $lake, string $file): void
    {
        $this->open->draw($lake, $file);
    }

    #[When('/^the owner says the way around "([^"]+)" is (\d+) km long(?:, by the clocks of "([^"]+)")?$/')]
    public function theOwnerSaysHowLong(string $lake, int $km, ?string $zone = null): void
    {
        $this->open->sayHowLong($lake, $km, $zone);
    }

    #[When('the owner removes :lake')]
    public function theOwnerRemoves(string $lake): void
    {
        $this->open->remove($lake);
    }

    #[Then('the laps that are kept are :laps')]
    public function theLapsAre(string $laps): void
    {
        Assert::same(implode(', ', $this->open->laps()), $laps);
    }

    /** @param array<array-key, mixed> $row */
    private static function column(array $row, string $name): string
    {
        return is_string($row[$name] ?? null) ? $row[$name] : '';
    }
}
