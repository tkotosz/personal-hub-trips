<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewSiteLakes\Data\NextSiteLakes;
use App\Application\RenewSiteLakes\RenewSiteLakes;
use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SaveLakeList\SaveLakeList;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowPublicLakes\Data\PublicLakesQuery;
use App\Application\ShowPublicLakes\ShowPublicLakes;
use App\Domain\NoSuchPage;
use App\Domain\PublicLakeList;
use App\Domain\Slug;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\Json;
use App\Tests\Support\InventedLake;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of the list of the lakes on the owner's site (features/show_lakes_on_site.feature). */
final readonly class LakesOnSiteContext implements Context
{
    public function __construct(
        private Pipelines $pipelines,
        private OwnersLakes $lakes,
        private LastResult $last,
        private InMemoryActivities $activities,
    ) {
    }

    #[Given('the list :title is on the site')]
    public function itIsOnTheSite(string $title): void
    {
        $this->theOwnerShows($title);
        $this->itIsRenewed();
    }

    #[When('/^the owner shows the list "([^"]*)" on the site(?:, with the line "([^"]+)")?$/')]
    public function theOwnerShows(string $title, ?string $line = null): void
    {
        $line = $line === '(too long)' ? str_repeat('a', 201) : $line;
        $this->last->value = $this->pipelines->run(SaveLakeList::class, new LakeListToSave($title, $line, true));
    }

    #[When('/^(while the services answer, )?the owner calls the list "([^"]+)"$/')]
    public function theOwnerCallsIt(string $while, string $title): void
    {
        $save = fn () => $this->pipelines->run(SaveLakeList::class, new LakeListToSave($title, null, false));
        if ($while === '') {
            $this->last->value = $save();
        } else {
            $this->activities->meanwhile = $save;
        }
    }

    #[When('the owner adds the lake :name, :km km around')]
    public function theOwnerAdds(string $name, int $km): void
    {
        $this->lakes->add(InventedLake::named($name, 1000 * $km));
    }

    #[When('the list of the lakes is renewed')]
    public function itIsRenewed(): void
    {
        $renewed = $this->pipelines->run(RenewSiteLakes::class, new NextSiteLakes());
        Assert::isInstanceOf($renewed, ShownLakes::class);
    }

    #[Then('the list of the lakes does not have to be renewed')]
    public function nothingToRenew(): void
    {
        $renewed = $this->pipelines->run(RenewSiteLakes::class, new NextSiteLakes());
        Assert::isInstanceOf($renewed, NothingToRenew::class);
    }

    #[Then('visitors see no list of lakes')]
    public function visitorsSeeNone(): void
    {
        $list = $this->pipelines->run(ShowPublicLakes::class, new PublicLakesQuery());
        Assert::isInstanceOf($list, NoSuchPage::class);
    }

    /** Each with how many laps there were around it. */
    #[Then('/^visitors see the list "([^"]+)" with "([^"]+)"$/')]
    public function visitorsSee(string $title, string $lakes): void
    {
        $list = Json::object(json_decode($this->list()->json, true));
        Assert::same($list->text('title'), $title);
        Assert::same(implode(', ', array_map(
            static fn (Json $lake): string => $lake->text('name') . ' ' . (int) $lake->in('sums')->number('count'),
            $list->list('lakes'),
        )), $lakes);
    }

    #[Then('the list says nothing of :one, :two or :three')]
    public function itSaysNothingOf(string $one, string $two, string $three): void
    {
        foreach ([$one, $two, $three] as $words) {
            Assert::notContains($this->list()->json, $words);
        }
    }

    #[Then('/^the list leads to (?:no page|"([^"]+)")$/')]
    public function itLeadsTo(?string $slug = null): void
    {
        Assert::same(
            array_values(array_map(static fn (Slug $page): string => $page->asString(), $this->list()->pages)),
            $slug === null ? [] : [$slug],
        );
    }

    private function list(): PublicLakeList
    {
        $list = $this->pipelines->run(ShowPublicLakes::class, new PublicLakesQuery());
        Assert::isInstanceOf($list, PublicLakeList::class);

        return $list;
    }
}
