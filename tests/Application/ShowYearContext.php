<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AllowDaysOff\AllowDaysOff;
use App\Application\AllowDaysOff\Data\DaysToAllow;
use App\Application\ShowYear\Data\YearQuery;
use App\Application\ShowYear\ReadModel\ShownYear;
use App\Application\ShowYear\ShowYear;
use App\Application\YearTrip;
use App\Domain\EncodedLine;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowYear and the AllowDaysOff use case (features/show_year.feature). */
final class ShowYearContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner opens the year :year')]
    public function theOwnerOpensTheYear(int $year): void
    {
        $this->last->value = $this->pipelines->run(ShowYear::class, new YearQuery($year));
    }

    #[When('the owner says they have :days days off in :year')]
    public function theOwnerHasDaysOff(int $days, int $year): void
    {
        $this->last->value = $this->pipelines->run(AllowDaysOff::class, new DaysToAllow($year, $days));
    }

    #[Then('its trips are:')]
    public function itsTripsAre(TableNode $expected): void
    {
        Assert::same(array_map(static fn (YearTrip $shown): array => [
            'name' => $shown->trip->name->asString(),
            'state' => strtolower($shown->state->value),
            'sleep' => $shown->trip->head === null ? 'no plan' : $shown->trip->head->fields['sleep'] ?? '',
            'rides' => (string) $shown->trip->rideDays(),
            'km' => (string) round($shown->trip->meters() / 1000),
            'climb' => (string) $shown->trip->climbMeters(),
            'lines' => implode(', ', array_map(
                static fn (string $line): string => count(EncodedLine::read($line)) . ' points',
                $shown->trip->outline(),
            )),
        ], $this->year()->trips), $expected->getHash());
    }

    #[Then('/^there are (\d+) days off in it$/')]
    public function thereAreDaysOff(int $days): void
    {
        Assert::same($this->year()->daysOff, $days);
    }

    #[Then('it is not said how many days off there are')]
    public function daysOffAreNotSaid(): void
    {
        Assert::null($this->year()->daysOff);
    }

    private function year(): ShownYear
    {
        Assert::isInstanceOf($this->last->value, ShownYear::class);

        return $this->last->value;
    }
}
