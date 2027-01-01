<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lap;

/** A lap around a lake, by its id. */
final readonly class FindLap
{
    public static function of(Lake $lake, string $id): Lap|InvalidValue
    {
        return array_find($lake->laps, static fn (Lap $lap): bool => $lap->id->asString() === $id)
            ?? new InvalidValue('lapId', 'NOT_FOUND', 'This lake has no such lap.');
    }
}
