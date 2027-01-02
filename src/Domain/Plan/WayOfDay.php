<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/**
 * Which way of a day is meant: its own, that of a version, or another way.
 *
 * @phpstan-import-type Route from PlanRoute
 */
final readonly class WayOfDay
{
    /**
     * @param ?int $version counted from 0
     * @param ?int $otherWay counted from 0
     */
    public function __construct(public ?int $version = null, public ?int $otherWay = null)
    {
    }

    public function isIn(PlanDay $day): bool
    {
        return match (true) {
            $this->version !== null => isset($day->fields['versions'][$this->version]),
            $this->otherWay !== null => isset($day->fields['otherWays'][$this->otherWay]),
            default => true,
        };
    }

    /** @return ?Route */
    public function routeOf(PlanDay $day): ?array
    {
        return match (true) {
            $this->version !== null => $day->fields['versions'][$this->version]['route'] ?? null,
            $this->otherWay !== null => $day->fields['otherWays'][$this->otherWay]['route'] ?? null,
            default => $day->fields['route'],
        };
    }

    public function notFound(): PlanMistakes
    {
        return $this->version === null
            ? PlanMistakes::one(['ofOtherWay'], 'NOT_FOUND', 'The day has no such other way: they are counted from 0.')
            : PlanMistakes::noSuchVersion();
    }
}
