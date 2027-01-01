<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\ShowYear\ReadModel\ShownYear;
use App\Application\YearTrip;
use App\Domain\Day;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanRoute;
use App\Domain\Plan\PlanVersion;

/**
 * A year as the schema's type `TripYear`, and a trip's plan as `TripPlan`. A plan is kept in the words of the schema
 * already: only what is another type there is changed here.
 *
 * @phpstan-import-type Route from PlanRoute
 * @phpstan-import-type Version from PlanVersion
 */
final readonly class PlanFields
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function year(ShownYear $shown): array
    {
        return [
            'year' => $shown->year,
            'daysOffAllowance' => $shown->daysOff,
            'trips' => array_map(self::trip(...), $shown->trips),
        ];
    }

    /**
     * @param callable(): array<string, string> $pictures of its sights, by name; called once, when one is asked for
     * @return array<string, mixed>
     */
    public static function plan(ShownPlan $shown, callable $pictures): array
    {
        $trip = $shown->trip->trip;
        $loaded = null;
        $picture = static function (string $name) use ($pictures, &$loaded): ?string {
            $loaded ??= $pictures();

            return $loaded[$name] ?? null;
        };

        return [
            'trip' => self::trip($shown->trip),
            'timeZone' => $trip->zone->asString(),
            'head' => self::head($shown->trip, $shown->plan->head),
            'days' => array_map(
                static fn (int $index, Day $day): array => self::day($shown->plan->day($index + 1), $day, $picture),
                array_keys($trip->period->days),
                $trip->period->days,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function trip(YearTrip $shown): array
    {
        $trip = $shown->trip;

        return [
            'id' => $trip->id->asString(),
            'name' => $trip->name->asString(),
            'from' => $trip->period->first()->asString(),
            'to' => $trip->period->last()->asString(),
            'state' => $shown->state->value,
            'plan' => $trip->head === null ? null : self::head($shown, $trip->head),
            'rideDayCount' => $trip->rideDays(),
            'distanceMeters' => $trip->meters(),
            'climbMeters' => $trip->climbMeters(),
            'outline' => $trip->outline(),
        ];
    }

    /** @return array<string, mixed> */
    private static function head(YearTrip $shown, PlanHead $head): array
    {
        $fields = $head->fields;
        // a trip that got shorter keeps what was said of the days it lost
        $has = static fn (int $number): bool => $number <= count($shown->trip->period->days);

        return [
            ...$fields,
            'daysOff' => array_values(array_filter($fields['daysOff'], $has)),
            'workDays' => array_values(array_filter($fields['workDays'], $has)),
            'ideas' => array_map(static fn (string $id): array => ['id' => $id], $fields['ideaIds']),
            'trail' => $shown->trail === null
                ? null
                : ['id' => $fields['trailId'], 'name' => $shown->trail->asString()],
            'stages' => $shown->trail === null ? [] : $fields['stages'],
            'files' => array_map(static fn (array $file): array => [
                'name' => $file['name'],
                'note' => $file['note'],
                'file' => ['id' => $file['fileId']],
            ], $fields['files']),
        ];
    }

    /**
     * @param callable(string): ?string $picture
     * @return array<string, mixed>
     */
    private static function day(PlanDay $plan, Day $day, callable $picture): array
    {
        $fields = $plan->fields;

        return [
            ...$fields,
            'number' => $plan->number,
            'day' => $day->asString(),
            'version' => $plan->version,
            'route' => self::route($fields['route']),
            'versions' => array_map(
                static fn (array $version): array => [...$version, 'route' => self::route($version['route'])],
                $fields['versions'],
            ),
            'otherWays' => array_map(
                static fn (array $way): array => [...$way, 'route' => self::route($way['route'])],
                $fields['otherWays'],
            ),
            'sights' => array_map(static fn (array $sight): array => [
                ...$sight,
                // called by GraphQL only when it is asked for
                'picture' => static fn (): ?string => $sight['picture'] === null ? null : $picture($sight['picture']),
            ], $fields['sights']),
        ];
    }

    /**
     * @param ?Route $route
     * @return ?array<string, mixed>
     */
    private static function route(?array $route): ?array
    {
        return $route === null
            ? null
            : [...$route, 'file' => $route['fileId'] === null ? null : ['id' => $route['fileId']]];
    }
}
