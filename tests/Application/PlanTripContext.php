<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangePlan\ChangePlan;
use App\Application\ChangePlan\Data\PlanChange;
use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\TickTodo\Data\TodoToTick;
use App\Application\TickTodo\TickTodo;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use App\Infrastructure\InMemory\InMemoryFiles;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangePlan and the TickTodo use case (features/plan_trip.feature), and of every refused plan. */
final class PlanTripContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly OpenPlan $plan,
        private readonly LastResult $last,
        private readonly InMemoryFiles $files,
        private readonly OpenTrail $trail,
    ) {
    }

    #[When('the owner makes the trip :name from the ideas :ideas')]
    public function theOwnerMakesATripFromIdeas(string $name, string $ideas): void
    {
        $this->last->value = $this->pipelines->run(CreateTrip::class, new TripToCreate(
            $name,
            '2026-05-01',
            '2026-05-03',
            'Europe/London',
            explode(', ', $ideas),
            areDatesSettled: false,
        ));
        $this->open->trip = $this->last->value instanceof Trip ? $this->last->value : null;
    }

    #[Given('this is planned for the trip:')]
    public function thisIsPlanned(TableNode $fields): void
    {
        $this->change(OpenPlan::fields($fields));
        Assert::isInstanceOf($this->last->value, Trip::class);
    }

    #[When('the owner changes the plan:')]
    public function theOwnerChangesThePlan(TableNode $fields): void
    {
        $this->change(OpenPlan::fields($fields));
    }

    #[Given('the trip is planned on the stages :stages of the trail')]
    public function theTripIsPlannedOnStages(string $stages): void
    {
        $this->theOwnerPlansTheTripOnStages($stages);
        Assert::isInstanceOf($this->last->value, Trip::class);
    }

    #[When('the owner plans the trip on the stages :stages of the trail')]
    public function theOwnerPlansTheTripOnStages(string $stages): void
    {
        $this->change([
            'trailId' => $this->trail->id(),
            'stages' => array_map(intval(...), explode(', ', $stages)),
        ]);
    }

    #[When('the owner changes the plan of a trip that is not there')]
    public function theOwnerChangesNoPlan(): void
    {
        $this->last->value = $this->pipelines->run(ChangePlan::class, new PlanChange('none', ['summary' => 'None']));
    }

    #[When('/^the owner says "([^"]+)" is (not )?done$/')]
    public function theOwnerTicks(string $what, string $not = ''): void
    {
        $todo = array_find(
            $this->plan->shown()->plan->head->fields['todos'],
            static fn (array $todo): bool => $todo['what'] === $what,
        );
        $this->last->value = $this->pipelines->run(
            TickTodo::class,
            new TodoToTick($this->open->id(), $todo['id'] ?? 'none', $not === ''),
        );
    }

    #[Then('the trip is planned')]
    public function theTripIsPlanned(): void
    {
        Assert::false($this->plan->shown()->plan->isNew);
    }

    #[Then('nothing is planned for the trip')]
    public function nothingIsPlanned(): void
    {
        Assert::true($this->plan->shown()->plan->isNew);
    }

    #[Then('the plan says:')]
    public function thePlanSays(TableNode $expected): void
    {
        $fields = $this->plan->shown()->plan->head->fields;
        // generated ones are checked by what is done with them
        $fields['todos'] = array_map(
            static fn (array $todo): array => array_diff_key($todo, ['id' => true]),
            $fields['todos'],
        );
        foreach (OpenPlan::fields($expected) as $name => $value) {
            Assert::same($fields[$name] ?? null, $value, "$name is %s, not %s");
        }
    }

    #[Then('/^"([^"]+)" is (not )?a thing that is done$/')]
    public function itIsDone(string $what, string $not = ''): void
    {
        $done = array_column($this->plan->shown()->plan->head->fields['todos'], 'isDone', 'what');
        Assert::same($done[$what] ?? null, $not === '');
    }

    #[Then('the plan is an outing on :trail')]
    public function itIsAnOutingOn(string $trail): void
    {
        Assert::same($this->plan->shown()->trip->trail?->asString(), $trail);
    }

    #[Then('it is refused at:')]
    public function itIsRefusedAt(TableNode $expected): void
    {
        Assert::isInstanceOf($this->last->value, PlanMistakes::class);
        $lines = array_map(static fn (PlanMistake $mistake): string
            => implode('.', $mistake->path) . ": $mistake->code", $this->last->value->all);
        // as texts: a failure shows both
        Assert::same(implode("\n", $lines), implode("\n", array_map(
            static fn (array $row): string => "{$row['where']}: {$row['code']}",
            $expected->getHash(),
        )));
    }

    #[Given('/^the hub has the file "([^"]+)", a ride of ([\d., -]+) km( without heights)?$/')]
    public function theHubHasTheFile(string $name, string $parts, string $without = ''): void
    {
        $this->files->files[$name] = OpenPlan::gpx($parts . $without);
    }

    #[Then('/^the trip\'s folder in the hub has "([^"]+)", the ride of ([\d., -]+) km$/')]
    public function theTripsFolderHas(string $name, string $parts): void
    {
        $id = array_search("trips/{$this->open->id()}/$name", $this->files->paths, true);
        Assert::string($id, "There is no $name: " . implode(', ', $this->files->paths));
        Assert::same($this->files->files[$id] ?? null, OpenPlan::gpx($parts), 'It is not the same to the last byte');
    }

    #[Then('the trip\'s folder in the hub has :count file(s)')]
    public function theTripsFolderHasAsMany(int $count): void
    {
        Assert::count($this->files->paths, $count);
    }

    #[Then('nothing was put into the hub')]
    public function nothingWasPut(): void
    {
        Assert::same($this->files->paths, []);
    }

    /** @param array<string, mixed> $fields */
    private function change(array $fields): void
    {
        $this->last->value = $this->pipelines->run(ChangePlan::class, new PlanChange($this->open->id(), $fields));
    }
}
