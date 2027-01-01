<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Fill;

use App\Application\FillPlan\FillPlan;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Console\Command;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Tone;
use Turnout\Pipeline\Pipeline;

/**
 * `plans:fill`: a whole plan from one JSON document on the standard input (README, "Filling in a plan"): it makes the
 * trip, or fills in one that is there, and gives its id. With a mistake in it, nothing of it is kept.
 */
#[Command('plans:fill', 'Makes a trip with its plan, or fills one in, from a JSON document on the standard input')]
final readonly class FillCommand
{
    /** @return Pipeline<FillInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FillInput::class, 'Fill command')
            ->pipe(ReadDocument::class)
            ->pipe(FillPlan::class)
            ->pipe(static fn (Trip $trip): Outcome => Outcome::text($trip->id->asString()))
            ->pipeError(static fn (NoDocument $none): Outcome => Outcome::failure('The standard input is no JSON.'))
            ->pipeError(static fn (NoSuchTrip $none): Outcome => Outcome::failure('There is no such trip.'))
            ->pipeError(static fn (PlanMistakes $mistakes): Outcome => self::refused($mistakes))
            ->pipeError(SomethingBroke::class);
    }

    private static function refused(PlanMistakes $mistakes): Outcome
    {
        return new Outcome(Outcome::INVALID, [new Message(Tone::Error, [
            'Nothing was kept. What is wrong, with the way to it (places in a list are counted from 0):',
            ...array_map(static fn (PlanMistake $mistake): string => sprintf(
                '%s: %s (%s)',
                $mistake->path === [] ? 'the document' : implode('.', $mistake->path),
                $mistake->message,
                $mistake->code,
            ), $mistakes->all),
        ])]);
    }
}
