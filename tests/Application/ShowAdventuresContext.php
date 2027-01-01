<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ReadModel\ListedAdventure;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use App\Application\ShowAdventures\ShowAdventures;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowAdventures use case (features/show_adventures.feature). */
final class ShowAdventuresContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('/^today is (\S+)$/')]
    public function todayIs(string $day, TestClock $clock): void
    {
        $clock->set("{$day}T10:00:00Z");
    }

    #[When('the owner opens the list of adventures')]
    public function theOwnerOpensTheList(): void
    {
        $this->last->value = $this->pipelines->run(ShowAdventures::class, new AdventuresQuery());
    }

    #[Then('there are no adventures')]
    public function thereAreNone(): void
    {
        Assert::same($this->listed(), []);
    }

    #[Then('the adventures are:')]
    public function theAdventuresAre(TableNode $table): void
    {
        $rows = array_map(static fn (ListedAdventure $adventure): array => [
            'name' => $adventure->name->asString(),
            'from' => $adventure->from?->asString() ?? '',
            'to' => $adventure->to?->asString() ?? '',
            'state' => strtolower($adventure->state->value),
            'done' => $adventure->trail === null ? '' : sprintf(
                '%d of %d km',
                round($adventure->trail->progress->doneMeters() / 1000),
                round($adventure->trail->meters / 1000),
            ),
        ], $this->listed());

        Assert::same($rows, array_map(static fn (array $row): array => [
            'name' => $row['name'],
            'from' => $row['from'],
            'to' => $row['to'],
            'state' => $row['state'],
            'done' => $row['done'] ?? '',
        ], $table->getHash()));
    }

    #[Then('/^"([^"]+)" is (not )?shared and has (a|no) cover$/')]
    public function itIsShared(string $name, string $not, string $cover): void
    {
        $adventure = $this->called($name);
        Assert::same($adventure->isShared, $not === '');
        Assert::same($adventure->cover !== null, $cover === 'a');
    }

    #[Then('/^"([^"]+)" has (a|no) plan$/')]
    public function itIsPlanned(string $name, string $plan): void
    {
        Assert::same($this->called($name)->isPlanned, $plan === 'a');
    }

    private function called(string $name): ListedAdventure
    {
        $adventure = array_find(
            $this->listed(),
            static fn (ListedAdventure $adventure): bool => $adventure->name->asString() === $name,
        );
        Assert::notNull($adventure);

        return $adventure;
    }

    /** @return list<ListedAdventure> */
    private function listed(): array
    {
        Assert::isInstanceOf($this->last->value, ListedAdventures::class);

        return $this->last->value->adventures;
    }
}
