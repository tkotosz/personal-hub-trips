<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Presentation\Cli\Check\CheckCommand;
use App\Presentation\Cli\Fill\FillCommand;
use App\Presentation\Cli\Migrate\MigrateCommand;
use App\Presentation\Cli\Renew\RenewCommand;
use Turnout\Console\Commands;

/** The console commands `vendor/bin/turnout` lists beside its own: the `-migrate` and the `-worker` container run them. */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [
            CheckCommand::class,
            FillCommand::class,
            MigrateCommand::class,
            RenewCommand::class,
        ];
    }
}
