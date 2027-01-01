<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPublicPlans\Data\PublicPlans;
use App\Application\ShowPublicPlans\Data\PublicPlansQuery;
use App\Application\ShowPublicPlans\ShowPublicPlans;
use App\Domain\Plan\PublicPlan;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowPublicPlans use case (features/show_plans_on_site.feature). */
final class PublicPlansContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[Then('visitors read these plans:')]
    public function visitorsRead(TableNode $expected): void
    {
        Assert::same(array_map(static fn (PublicPlan $plan): array => [
            'name' => $plan->name,
            'summary' => $plan->summary ?? '',
            'month' => $plan->month,
            'km' => (string) ($plan->distanceMeters / 1000),
        ], $this->plans()), $expected->getHash());
    }

    #[Then('visitors read no plans')]
    public function visitorsReadNone(): void
    {
        Assert::same($this->plans(), []);
    }

    /** @return list<PublicPlan> */
    private function plans(): array
    {
        $shown = $this->pipelines->run(ShowPublicPlans::class, new PublicPlansQuery());
        Assert::isInstanceOf($shown, PublicPlans::class);

        return $shown->plans;
    }
}
