<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\Period;

/** The period between two days, as they were written. */
final readonly class CheckPeriod
{
    public static function between(string $from, string $to): Period|InvalidValue
    {
        $first = Day::from($from, 'from');
        if ($first instanceof InvalidValue) {
            return $first;
        }
        $last = Day::from($to, 'to');

        return $last instanceof InvalidValue ? $last : Period::from($first, $last);
    }
}
