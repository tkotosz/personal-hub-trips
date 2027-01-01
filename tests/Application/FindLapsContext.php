<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ShowLakes;
use App\Infrastructure\InMemory\InMemoryActivities;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Closure;
use Turnout\Pipelines;

/** The steps about laps that are found (features/find_laps.feature): what happens while the services answer. */
final class FindLapsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryActivities $activities,
        private readonly OpenLake $open,
    ) {
    }

    #[Given('the list of the lakes is opened while laps are looked for')]
    public function theListIsOpened(): void
    {
        $this->meanwhile(fn () => $this->pipelines->run(ShowLakes::class, new LakesQuery(null, false, false)));
    }

    #[Given('the owner adds a lap of :rides while laps are looked for')]
    public function theOwnerAdds(string $rides): void
    {
        $this->meanwhile(fn () => $this->open->addLap($rides));
    }

    #[Given('the owner draws :lake from :file while laps are looked for')]
    public function theOwnerDraws(string $lake, string $file): void
    {
        $this->meanwhile(fn () => $this->open->draw($lake, $file));
    }

    #[Given('the owner says the way around :lake is :km km long while laps are looked for')]
    public function theOwnerSaysHowLong(string $lake, int $km): void
    {
        $this->meanwhile(fn () => $this->open->sayHowLong($lake, $km));
    }

    #[Given('the owner removes :lake while laps are looked for')]
    public function theOwnerRemoves(string $lake): void
    {
        $this->meanwhile(fn () => $this->open->remove($lake));
    }

    /** @param Closure(): mixed $change */
    private function meanwhile(Closure $change): void
    {
        $this->activities->meanwhile = static function () use ($change): void {
            $change();
        };
    }
}
