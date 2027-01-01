<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChoosePlanVersion\ChoosePlanVersion;
use App\Application\ChoosePlanVersion\Data\VersionToChoose;
use App\Application\DrawPlanDay\Data\DayToDraw;
use App\Application\DrawPlanDay\DrawPlanDay;
use App\Application\SavePlanDay\Data\DayToSave;
use App\Application\SavePlanDay\SavePlanDay;
use App\Application\ShowPlanPictures\Data\PicturesQuery;
use App\Application\ShowPlanPictures\ReadModel\PlanPictures;
use App\Application\ShowPlanPictures\ShowPlanPictures;
use App\Domain\EncodedLine;
use App\Domain\Plan\PlanRoute;
use App\Domain\Trip;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\InventedRide;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the SavePlanDay, the DrawPlanDay and the ChoosePlanVersion use case (features/plan_days.feature).
 *
 * @phpstan-import-type Route from PlanRoute
 */
final class PlanDaysContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly OpenPlan $plan,
        private readonly InMemoryFiles $files,
        private readonly LastResult $last,
    ) {
    }

    #[Given('this is planned for day :number:')]
    public function thisIsPlanned(int $number, TableNode $fields): void
    {
        $this->save($number, $this->plan->day($number)->version, $fields);
        Assert::isInstanceOf($this->last->value, Trip::class);
    }

    #[When('the owner saves day :number:')]
    public function theOwnerSaves(int $number, TableNode $fields): void
    {
        $this->save($number, $this->plan->day($number)->version, $fields);
    }

    #[When('the owner saves day :number, read at version :version:')]
    public function theOwnerSavesAnOlderOne(int $number, int $version, TableNode $fields): void
    {
        $this->save($number, $version, $fields);
    }

    #[When('/^the owner draws day (\d+)(?:, version (\d+),)? from "([^"]+)"$/')]
    public function theOwnerDraws(int $number, string $version, string $file): void
    {
        $this->last->value = $this->pipelines->run(DrawPlanDay::class, new DayToDraw(
            $this->open->id(),
            $number,
            $version === '' ? null : (int) $version,
            $file,
        ));
    }

    #[When('the owner chooses version :version of day :number')]
    public function theOwnerChooses(int $version, int $number): void
    {
        $this->last->value = $this->pipelines->run(
            ChoosePlanVersion::class,
            new VersionToChoose($this->open->id(), $number, $version),
        );
    }

    #[Then('day :number is at version :version, called :title')]
    public function dayIsCalled(int $number, int $version, string $title): void
    {
        $day = $this->plan->day($number);
        Assert::same([$day->version, $day->fields['title'] ?? ''], [$version, $title]);
    }

    #[Then('day :number says:')]
    public function theDaySays(int $number, TableNode $expected): void
    {
        $fields = $this->plan->day($number)->fields;
        foreach (OpenPlan::fields($expected) as $name => $value) {
            Assert::same($fields[$name] ?? null, $value, "$name is %s, not %s");
        }
    }

    #[Then('on day :number version :version is chosen')]
    public function theVersionIsChosen(int $number, int $version): void
    {
        Assert::same($this->plan->day($number)->fields['chosen'], $version);
    }

    #[Then('/^the way of day (\d+)(?:, version (\d+),)? is (\d+) km, (\d+) m up, from (?:no|the) file(?: "(.+)")?$/')]
    public function theWayIs(int $number, string $version, int $km, int $climb, string $file = ''): void
    {
        $route = $this->route($number, $version);
        Assert::same(
            [(int) round($route['distanceMeters'] / 1000), $route['climbMeters'], $route['fileName'] ?? ''],
            [$km, $climb, $file],
        );
        Assert::same($route['fileId'] === null, $file === '');
    }

    #[Then('/^the file of day (\d+)(?:, version (\d+),)? is the ride of (.+?) km( without heights)?$/')]
    public function theFileIs(int $number, string $version, string $parts, string $without = ''): void
    {
        $file = $this->route($number, $version)['fileId'];
        Assert::same($this->files->files[$file ?? ''] ?? null, OpenPlan::gpx($parts . $without));
    }

    #[Then('day :number is a :kind')]
    public function dayIsA(int $number, string $kind): void
    {
        Assert::same($this->plan->day($number)->fields['kind'], $kind);
    }

    #[Then('/^its line has (\d+) points, the last one at (\d+) km$/')]
    public function itsLineHas(int $points, int $km): void
    {
        $route = $this->route(1, '');
        Assert::count(EncodedLine::read($route['line']), $points);
        Assert::count($route['alongMeters'], $points);
        Assert::count($route['heights'], $points);
        Assert::same((int) round((array_last($route['alongMeters']) ?? 0) / 1000), $km);
    }

    #[Then('day :number has no line')]
    public function itHasNoLine(int $number): void
    {
        $route = $this->route($number, '');
        Assert::same([$route['line'], $route['alongMeters'], $route['heights']], ['', [], []]);
    }

    #[Then('the way of day :number still has :fact')]
    public function theWayHasTheFact(int $number, string $fact): void
    {
        Assert::inArray($fact, array_column($this->route($number, '')['facts'], 'name'));
    }

    #[Then('along the way of day :number are :names')]
    public function alongTheWayAre(int $number, string $names): void
    {
        Assert::same(implode(', ', array_column($this->route($number, '')['points'], 'name')), $names);
    }

    #[Then('the ferry around on day :number leaves at :minutes')]
    public function theFerryLeavesAt(int $number, string $minutes): void
    {
        $legs = $this->plan->day($number)->fields['backup']['legs'] ?? [];
        Assert::same(array_map(static fn (array $leg): string => implode(', ', $leg['departures']), $legs), [$minutes]);
    }

    #[Then('day :number has the sights:')]
    public function theDayHasTheSights(int $number, TableNode $expected): void
    {
        Assert::same(array_map(static fn (array $sight): array => [
            'name' => $sight['name'],
            'along' => (string) $sight['alongMeters'],
            'off' => (string) $sight['offMeters'],
        ], $this->plan->day($number)->fields['sights']), $expected->getHash());
    }

    #[Then('the sights of day :number are:')]
    public function theSightsAre(int $number, TableNode $expected): void
    {
        $found = $this->pipelines->run(ShowPlanPictures::class, new PicturesQuery($this->open->trip()->id));
        Assert::isInstanceOf($found, PlanPictures::class);
        $sights = $this->plan->day($number)->fields['sights'];
        Assert::same(array_map(static fn (array $sight): array => [
            'name' => $sight['name'],
            'picture' => $sight['picture'] === null ? '' : InventedRide::shown($found->byName[$sight['picture']] ?? ''),
        ], $sights), $expected->getHash());
        $with = array_filter($sights, static fn (array $sight): bool => $sight['picture'] !== null);
        Assert::count($found->byName, count($with), 'Others are kept, too');
    }

    private function save(int $number, int $version, TableNode $fields): void
    {
        $this->last->value = $this->pipelines->run(
            SavePlanDay::class,
            new DayToSave($this->open->id(), $number, $version, OpenPlan::fields($fields)),
        );
    }

    /** @return Route */
    private function route(int $number, string $version): array
    {
        $day = $this->plan->day($number)->fields;

        return ($version === '' ? $day['route'] : $day['versions'][(int) $version]['route'] ?? null)
            ?? throw new LogicException("Day $number has no way");
    }
}
