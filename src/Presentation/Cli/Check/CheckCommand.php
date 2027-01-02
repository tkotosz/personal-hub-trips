<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Check;

use App\Application\CheckPlans\CheckPlans;
use App\Application\CheckPlans\Data\CheckedPlans;
use App\Application\CheckPlans\Data\PlansToCheck;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `plans:check`: reads the GPX files of all plans again, and says where a plan has something else. */
#[Command('plans:check', 'Says whether the ways and places of all plans are those of their GPX files')]
final readonly class CheckCommand
{
    /** @return Pipeline<CheckInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CheckInput::class, 'Check command')
            ->pipe(static fn (CheckInput $input): PlansToCheck => new PlansToCheck())
            ->pipe(CheckPlans::class)
            ->pipe(static fn (CheckedPlans $checked): Outcome => self::said($checked))
            ->pipeError(SomethingBroke::class);
    }

    private static function said(CheckedPlans $checked): Outcome
    {
        $lines = [
            ...array_map(static fn (array $one): string => sprintf(
                'Not as in its file: trip %s, day %d, way %d: %s',
                $one['trip'],
                $one['day'],
                $one['way'],
                $one['what'],
            ), $checked->different),
            sprintf(
                '%d ways are as in their files, %d are not, %d have no file that says where its places are.',
                $checked->same,
                count($checked->different),
                $checked->without,
            ),
        ];

        return $checked->different === []
            ? Outcome::text(implode("\n", $lines))
            : Outcome::failure(implode("\n", $lines));
    }
}
