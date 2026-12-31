<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ShowTrail;
use App\Domain\Trail;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The trail a scenario is about, the one put in last, and its page. */
final class OpenTrail
{
    public ?Trail $trail = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    public function id(): string
    {
        return ($this->trail ?? throw new LogicException('There is no trail in this scenario'))->id->asString();
    }

    public function open(): void
    {
        $this->last->value = $this->pipelines->run(ShowTrail::class, new TrailQuery($this->id()));
    }

    public function page(): ShownTrail
    {
        Assert::isInstanceOf($this->last->value, ShownTrail::class);

        return $this->last->value;
    }

    public function outing(string $name): ShownOuting
    {
        return array_find(
            $this->page()->outings,
            static fn (ShownOuting $outing): bool => $outing->activity->name === $name,
        ) ?? throw new LogicException("There is no outing $name on the page");
    }
}
