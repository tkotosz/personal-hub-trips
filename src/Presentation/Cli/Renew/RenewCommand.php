<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Renew;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/**
 * `shares:renew`: what the `-worker` container runs: the copies guests of shared trips and visitors of the owner's site
 * see are made anew after the owner's changes, and once an hour, then the list of the lakes there, and then the
 * previews of the site's pages, until stopped (Ctrl+C, or SIGTERM).
 *
 * @implements AnswersQuestions<RenewInput>
 */
#[Command('shares:renew', 'Keeps what guests and visitors of the owner\'s site see in step with it, until stopped')]
final readonly class RenewCommand implements AnswersQuestions
{
    /** @return Pipeline<RenewInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RenewInput::class, 'Renew command')
            ->pipe(RenewInRounds::class)
            ->pipeError(SomethingBroke::class);
    }

    public function answers(Terminal $terminal, object $input): array
    {
        return [Answer::to(RoundDone::class, static fn (RoundDone $round): null => null)];
    }
}
