<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangePlanPlaces\ChangePlanPlaces;
use App\Application\ChangePlanPlaces\Data\PlacesToChange;
use App\Application\CheckPlans\CheckPlans;
use App\Application\CheckPlans\Data\CheckedPlans;
use App\Application\CheckPlans\Data\PlansToCheck;
use App\Application\MakeGarminFile\Data\GarminFile;
use App\Application\MakeGarminFile\Data\WayFile;
use App\Application\MakeGarminFile\MakeGarminFile;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\WayOfDay;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\InventedPlaces;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use SimpleXMLElement;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangePlanPlaces, the MakeGarminFile and the CheckPlans use case (features/plan_places.feature). */
final class PlanPlacesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly OpenPlan $plan,
        private readonly InMemoryFiles $files,
        private readonly LastResult $last,
    ) {
    }

    #[Given('/^the file "([^"]+)" goes from km (\d+) to (\d+)(| and back), with these places:$/')]
    public function theFileHasPlaces(string $name, int $from, int $to, string $back, TableNode $places): void
    {
        $turns = [(float) $from, (float) $to, ...($back === '' ? [] : [(float) $from])];
        /** @var list<array<string, string>> $rows */
        $rows = $places->getHash();
        $this->files->files[$name] = InventedPlaces::gpx($turns, $rows);
    }

    #[Given('/^the file "([^"]+)" of another program goes from km (\d+) to (\d+), with these places:$/')]
    public function theOtherFileHasPlaces(string $name, int $from, int $to, TableNode $places): void
    {
        /** @var list<array<string, string>> $rows */
        $rows = $places->getHash();
        $this->files->files[$name] = InventedPlaces::ofAnotherProgram([(float) $from, (float) $to], $rows);
    }

    #[When('the owner changes the places of day :number:')]
    public function theOwnerChanges(int $number, TableNode $changes): void
    {
        $this->change($number, new WayOfDay(), $changes);
    }

    #[When('the owner changes the places of day :number, other way :way:')]
    public function theOwnerChangesAnotherWay(int $number, int $way, TableNode $changes): void
    {
        $this->change($number, new WayOfDay(null, $way), $changes);
    }

    #[When('the owner changes the places of day :number, read at version :version:')]
    public function theOwnerChangesAnOlderOne(int $number, int $version, TableNode $changes): void
    {
        $this->change($number, new WayOfDay(), $changes, $version);
    }

    #[Then('these places are along the way of day :number:')]
    public function thesePlacesAre(int $number, TableNode $expected): void
    {
        $this->notRefused();
        $this->arePlaces($this->plan->day($number)->fields['route']['points'] ?? [], $expected);
    }

    #[Then('these places are along the way of day :number, other way :way:')]
    public function thesePlacesAreAlongAnotherWay(int $number, int $way, TableNode $expected): void
    {
        $this->notRefused();
        $this->arePlaces($this->plan->day($number)->fields['otherWays'][$way]['route']['points'] ?? [], $expected);
    }

    #[Then('the sights of day :number are at:')]
    public function theSightsAreAt(int $number, TableNode $expected): void
    {
        $this->notRefused();
        Assert::same(array_map(static fn (array $sight): array => [
            'name' => $sight['name'],
            'longitude' => $sight['longitude'] === null ? '' : sprintf('%.3F', $sight['longitude']),
            'along' => (string) $sight['alongMeters'],
            'off' => (string) $sight['offMeters'],
        ], $this->plan->day($number)->fields['sights']), $expected->getHash());
    }

    #[Then('the file of day :number is another one than :file')]
    public function theFileIsAnother(int $number, string $file): void
    {
        $id = $this->plan->day($number)->fields['route']['fileId'] ?? null;
        Assert::string($id);
        Assert::notSame($id, $file);
        Assert::keyExists($this->files->files, $file, 'The one before is still there');
    }

    #[Then('the file of day :number for Garmin has the places:')]
    public function theFileForGarminHas(int $number, TableNode $expected): void
    {
        $file = $this->plan->day($number)->fields['route']['fileId'] ?? '';
        $made = $this->pipelines->run(MakeGarminFile::class, new WayFile($this->open->id(), $file));
        Assert::isInstanceOf($made, GarminFile::class);
        self::isForGarmin($made->gpx, array_map(strval(...), $expected->getColumn(0)));
    }

    /** @param list<string> $names */
    public static function isForGarmin(string $gpx, array $names): void
    {
        $read = new SimpleXMLElement($gpx);
        $found = $points = [];
        foreach ($read->trk->trkseg->trkpt as $point) {
            $points[] = [(float) $point['lat'], (float) $point['lon']];
        }
        foreach ($read->wpt as $place) {
            $found[] = (string) $place->name;
            $at = [(float) $place['lat'], (float) $place['lon']];
            Assert::inArray($at, $points, "$place->name is not on the track");
        }
        Assert::same($found, $names);
    }

    #[Then('there is no file for Garmin of :file')]
    public function thereIsNone(string $file): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(MakeGarminFile::class, new WayFile($this->open->id(), $file)),
            NoSuchTrip::class,
        );
    }

    #[When('someone puts another file in the place of :file, from km :from to :to')]
    public function someonePutsAnother(string $file, int $from, int $to): void
    {
        $this->files->files[$file] = InventedPlaces::gpx([(float) $from, (float) $to], []);
    }

    #[Then('/^of the ways of all plans (\d+) (?:is|are) as in (?:its file|their files), (\d+) (?:is|are) not$/')]
    public function ofAllWays(int $same, int $different): void
    {
        $checked = $this->pipelines->run(CheckPlans::class, new PlansToCheck());
        Assert::isInstanceOf($checked, CheckedPlans::class);
        Assert::same([$checked->same, count($checked->different)], [$same, $different]);
    }

    private function change(int $number, WayOfDay $way, TableNode $changes, ?int $version = null): void
    {
        $this->last->value = $this->pipelines->run(ChangePlanPlaces::class, new PlacesToChange(
            $this->open->id(),
            $number,
            $version ?? $this->plan->day($number)->version,
            $way,
            OpenPlan::fields($changes),
        ));
    }

    private function notRefused(): void
    {
        $mistakes = $this->last->value instanceof PlanMistakes ? $this->last->value->all : [];
        Assert::same(array_column($mistakes, 'message'), []);
    }

    /** @param list<array{name: string, kind: string, alongMeters: int, offMeters: ?int}> $points */
    private function arePlaces(array $points, TableNode $expected): void
    {
        $found = array_map(static fn (array $point): string => implode(' | ', [
            $point['name'],
            $point['kind'],
            round($point['alongMeters'] / 1000, 1),
            $point['offMeters'],
        ]), $points);
        Assert::same(implode("\n", $found), implode("\n", array_map(
            static fn (array $row): string => implode(' | ', $row),
            $expected->getHash(),
        )));
    }
}
