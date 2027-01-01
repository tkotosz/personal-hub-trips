<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\AdventureId;
use App\Domain\Renewals;
use DateTimeImmutable;

/** The queue of the copies in memory: for the tests. */
final readonly class InMemoryRenewals implements Renewals
{
    public function __construct(private InMemoryShares $shares, private InMemorySite $site)
    {
    }

    public function next(
        DateTimeImmutable $before,
        DateTimeImmutable $unfinishedBefore,
        DateTimeImmutable $now,
    ): ?AdventureId {
        $waiting = [
            ...array_values($this->shares->waiting($before)),
            ...array_values($this->site->waiting($before, $unfinishedBefore)),
        ];
        // null, never tried, is before every time
        usort($waiting, static fn (array $a, array $b): int => [$a[1], $a[2]] <=> [$b[1], $b[2]]);
        $next = $waiting[0][0] ?? null;
        if ($next !== null) {
            $this->shares->try($next->id, $now);
            $this->site->try($next->id, $now);
        }

        return $next;
    }
}
